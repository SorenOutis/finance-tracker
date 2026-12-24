<?php

namespace App\Services\Admin;

use App\Models\AdminActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records administrative activity. Append-only: no update or delete helpers.
 * Sensitive values are redacted before anything is persisted.
 */
class AuditLogger
{
    /** Keys whose values must never reach the audit table. */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'api_key',
        'key',
        'secret',
        'token',
        'pin',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'access_token',
        'refresh_token',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function log(
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        string $severity = 'info',
        ?string $reason = null,
    ): AdminActivityLog {
        $admin = Auth::user();
        $request = request();

        return AdminActivityLog::create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'severity' => in_array($severity, AdminActivityLog::SEVERITIES, true) ? $severity : 'info',
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'reason' => $reason,
            'metadata' => self::redact($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 1000),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[redacted]';

                continue;
            }
            $clean[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $clean;
    }
}
