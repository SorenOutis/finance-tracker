<?php

namespace App\Rules;

use App\Services\Ai\EndpointResolver;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use RuntimeException;
use Throwable;

/**
 * Accepts only public HTTPS URLs. Blocks localhost, private and reserved IP
 * ranges (IPv4 and IPv6), internal host names, credentials in URLs, and host
 * names that resolve to non-public addresses.
 */
class PublicHttpsEndpoint implements ValidationRule
{
    /**
     * Reserved and internal host name suffixes that must never be requested.
     *
     * @var array<int, string>
     */
    private const BLOCKED_SUFFIXES = [
        'localhost',
        'local',
        'internal',
        'lan',
        'localdomain',
        'home.arpa',
        'test',
        'example',
        'invalid',
        'onion',
    ];

    /**
     * @var array<int, string>
     */
    private const BLOCKED_IPV4 = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '255.255.255.255/32',
    ];

    /**
     * @var array<int, string>
     */
    private const BLOCKED_IPV6 = [
        '::/128',
        '::1/128',
        '::ffff:0:0/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '100::/64',
        '2001:2::/48',
        '2001:10::/28',
        '2001:20::/28',
        '2001:db8::/32',
        '2002::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail('The :attribute must be a public HTTPS URL that resolves to a public address. Localhost, private addresses, and internal host names are not allowed.');
        }
    }

    /**
     * Validates both the URL syntax and the addresses its host resolves to.
     */
    public static function allows(string $url): bool
    {
        return self::resolvePublic($url) !== null;
    }

    /**
     * Resolves the host once and returns only public addresses. The same
     * addresses must be pinned for the outgoing HTTP request.
     *
     * @return array{host:string,port:int,ips:array<int,string>}|null
     */
    public static function resolvePublic(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || str_contains($host, '%')) {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        if ($port < 1 || $port > 65535) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! self::isPublicIp($host)) {
                return null;
            }

            return ['host' => $host, 'port' => $port, 'ips' => [$host]];
        }

        $host = rtrim($host, '.');
        if ($host === '' || ! str_contains($host, '.')) {
            return null;
        }

        foreach (explode('.', $host) as $label) {
            if (! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label)) {
                return null;
            }
        }

        $tld = substr($host, strrpos($host, '.') + 1);
        if (preg_match('/^\d+$/', $tld)) {
            return null;
        }

        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return null;
            }
        }

        $ips = self::resolver()->resolve($host);
        if ($ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return null;
            }
        }

        return [
            'host' => $host,
            'port' => $port,
            'ips' => array_values(array_unique($ips)),
        ];
    }

    /**
     * Builds HTTP client options that pin the validated addresses in cURL and
     * disable redirects, so DNS cannot change between validation and request.
     *
     * @return array<string, mixed>
     */
    public static function requestOptions(string $url): array
    {
        $target = self::resolvePublic($url);
        if ($target === null) {
            throw new RuntimeException('AI endpoint must resolve to a public HTTPS address.');
        }

        if (! defined('CURLOPT_RESOLVE')) {
            throw new RuntimeException('The cURL DNS pinning option is unavailable.');
        }

        $addresses = array_map(
            fn (string $ip): string => str_contains($ip, ':') ? '['.$ip.']' : $ip,
            $target['ips'],
        );

        $curl = [
            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.implode(',', $addresses)],
            CURLOPT_FOLLOWLOCATION => false,
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $curl[CURLOPT_PROTOCOLS_STR] = 'https';
        } elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $curl[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }

        return [
            'allow_redirects' => false,
            'curl' => $curl,
        ];
    }

    public static function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');
        if ($ip === '' || str_contains($ip, '%')) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            foreach (self::BLOCKED_IPV4 as $cidr) {
                if (self::inCidr($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $binary = @inet_pton($ip);
            if ($binary === false || strlen($binary) !== 16) {
                return false;
            }

            // Block IPv4-compatible (::/96), IPv4-mapped (::ffff:0:0/96),
            // and NAT64 (64:ff9b::/96) addresses.
            if (substr($binary, 0, 12) === str_repeat("\0", 12)) {
                return false;
            }
            if (substr($binary, 0, 10) === str_repeat("\0", 10)
                && ord($binary[10]) === 0xFF
                && ord($binary[11]) === 0xFF) {
                return false;
            }
            if (substr($binary, 0, 12) === "\x00\x64\xff\x9b".str_repeat("\0", 8)) {
                return false;
            }

            foreach (self::BLOCKED_IPV6 as $cidr) {
                if (self::inCidr($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);
        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);
        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        $remainingBits = $bits % 8;

        if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
            return false;
        }
        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBinary[$fullBytes]) & $mask) === (ord($subnetBinary[$fullBytes]) & $mask);
    }

    private static function resolver(): EndpointResolver
    {
        if (function_exists('app')) {
            try {
                return app(EndpointResolver::class);
            } catch (Throwable) {
                // Fall back to a direct resolver outside a booted container.
            }
        }

        return new EndpointResolver;
    }
}
