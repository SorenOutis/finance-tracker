<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only public HTTPS URLs. Blocks localhost, private and reserved IP
 * ranges, internal host names, and URLs that embed credentials so the server
 * cannot be pointed at internal addresses.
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

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail('The :attribute must be a public HTTPS URL. Localhost, private addresses, and internal host names are not allowed.');
        }
    }

    public static function allows(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }

        if (strtolower($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if ($host === '' || str_contains($host, '%')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $host = rtrim($host, '.');
        if (! str_contains($host, '.')) {
            return false;
        }

        foreach (explode('.', $host) as $label) {
            if (! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label)) {
                return false;
            }
        }

        $tld = substr($host, strrpos($host, '.') + 1);
        if (preg_match('/^\d+$/', $tld)) {
            return false;
        }

        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return false;
            }
        }

        return true;
    }
}
