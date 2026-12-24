<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('users.view');
    }

    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    public function update(User $user, User $model): bool
    {
        if (! $user->can('users.update')) {
            return false;
        }

        return ! $this->isProtectedSuperAdminTarget($user, $model);
    }

    public function suspend(User $user, User $model): bool
    {
        if (! $user->can('users.suspend') || $user->id === $model->id) {
            return false;
        }

        if ($this->isProtectedSuperAdminTarget($user, $model)) {
            return false;
        }

        return ! ($model->isSuperAdmin() && User::role('super_admin')->count() <= 1);
    }

    public function restore(User $user, User $model): bool
    {
        if (! $user->can('users.restore')) {
            return false;
        }

        return ! $this->isProtectedSuperAdminTarget($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        if (! $user->can('users.delete') || $user->id === $model->id) {
            return false;
        }

        if ($this->isProtectedSuperAdminTarget($user, $model)) {
            return false;
        }

        // Never remove the final super admin.
        return ! ($model->isSuperAdmin() && User::role('super_admin')->count() <= 1);
    }

    /**
     * Only a super admin may grant or change roles, and the final super admin
     * can never be demoted.
     */
    public function manageRoles(User $user, User $model): bool
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        return ! ($model->isSuperAdmin() && User::role('super_admin')->count() <= 1);
    }

    /**
     * Non-super-admins may never modify an account holding the super_admin role.
     */
    private function isProtectedSuperAdminTarget(User $actor, User $target): bool
    {
        return $target->isSuperAdmin() && ! $actor->isSuperAdmin();
    }
}
