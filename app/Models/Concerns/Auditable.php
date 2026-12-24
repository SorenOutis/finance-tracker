<?php

namespace App\Models\Concerns;

use App\Services\Admin\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Logs create/update/delete events performed by administrators.
 * Customer-initiated changes are not recorded as administrative activity.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        $log = function (string $event, Model $model): void {
            $actor = Auth::user();

            if (! $actor || ! method_exists($actor, 'hasAnyRole') || ! $actor->hasAnyRole(self::auditRoles())) {
                return;
            }

            $prefix = str(class_basename($model))->snake()->toString();
            $metadata = $event === 'deleted'
                ? ['deleted' => true]
                : ['changes' => array_keys($model->getChanges())];

            AuditLogger::log($prefix.'.'.$event, $model, $metadata);
        };

        static::created(fn (Model $model) => $log('created', $model));
        static::updated(fn (Model $model) => $log('updated', $model));
        static::deleted(fn (Model $model) => $log('deleted', $model));
    }

    /**
     * @return list<string>
     */
    private static function auditRoles(): array
    {
        return [
            'super_admin',
            'platform_admin',
            'user_manager',
            'support_agent',
            'finance_manager',
            'ai_operations',
            'auditor',
        ];
    }
}
