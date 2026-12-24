<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the administrative roles and granular permissions.
 * Idempotent: safe to run repeatedly.
 */
class AdminRolesAndPermissionsSeeder extends Seeder
{
    /**
     * Role => permissions. The super admin receives every permission.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        'super_admin' => ['*'],
        'platform_admin' => [
            'dashboard.view',
            'users.view',
            'analytics.view',
            'announcements.view', 'announcements.manage',
            'feature_flags.view',
            'settings.view',
            'support.view',
            'system.health.view',
        ],
        'user_manager' => [
            'dashboard.view',
            'users.view', 'users.update', 'users.suspend', 'users.restore',
            'support.view', 'support.manage',
            'audit.view',
        ],
        'support_agent' => [
            'dashboard.view',
            'users.view',
            'support.view', 'support.manage',
        ],
        'finance_manager' => [
            'dashboard.view',
            'subscriptions.view', 'subscriptions.manage',
            'analytics.view',
        ],
        'ai_operations' => [
            'dashboard.view',
            'ai.providers.view', 'ai.providers.manage', 'ai.providers.test',
            'ai.usage.view', 'ai.usage.export',
        ],
        'auditor' => [
            'dashboard.view',
            'analytics.view',
            'audit.view', 'audit.export',
            'settings.view',
            'security.view',
        ],
    ];

    /**
     * @var list<string>
     */
    public const PERMISSIONS = [
        'dashboard.view',
        'users.view', 'users.create', 'users.update', 'users.suspend', 'users.restore', 'users.delete',
        'roles.view', 'roles.create', 'roles.update', 'roles.delete',
        'subscriptions.view', 'subscriptions.manage',
        'ai.providers.view', 'ai.providers.manage', 'ai.providers.test', 'ai.usage.view', 'ai.usage.export',
        'analytics.view', 'analytics.export',
        'audit.view', 'audit.export',
        'settings.view', 'settings.update',
        'security.view', 'security.manage',
        'system.health.view', 'system.maintenance.manage',
        'feature_flags.view', 'feature_flags.manage',
        'announcements.view', 'announcements.manage',
        'support.view', 'support.manage',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $all = collect(self::PERMISSIONS)->all();

        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissions === ['*'] ? $all : $permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
