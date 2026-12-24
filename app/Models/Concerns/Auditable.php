<?php

namespace App\Models\Concerns;

use App\Services\Admin\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Logs create/update/delete events performed by administrators and stamps
 * actor columns where the model supports them (created_by / updated_by).
 * Customer-initiated changes are not recorded as administrative activity.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::creating(function (Model $model): void {
            $actor = Auth::user();

            if (! $actor) {
                return;
            }

            if ($model->isFillable('created_by') && $model->getAttribute('created_by') === null) {
                $model->setAttribute('created_by', $actor->getAuthIdentifier());
            }

            if ($model->isFillable('updated_by')) {
                $model->setAttribute('updated_by', $actor->getAuthIdentifier());
            }
        });

        static::updating(function (Model $model): void {
            $actor = Auth::user();

            if ($actor && $model->isFillable('updated_by')) {
                $model->setAttribute('updated_by', $actor->getAuthIdentifier());
            }
        });

        $log = function (string $event, Model $model): void {
            $actor = Auth::user();

            if (! $actor || ! method_exists($actor, 'hasAnyRole') || ! $actor->hasAnyRole(self::auditRoles())) {
                return;
            }

            if (method_exists($model, 'shouldAuditEvent') && ! $model->shouldAuditEvent($event)) {
                return;
            }

            $prefix = str(class_basename($model))->snake()->toString();
            $metadata = match ($event) {
                'deleted' => ['deleted' => true],
                'created' => ['changes' => array_keys($model->getAttributes())],
                default => ['changes' => array_keys($model->getChanges())],
            };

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
