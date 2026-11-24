<?php

namespace App\Policies;

use App\Models\Farmer;
use App\Models\User;
use App\Services\DataScope;

class FarmerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin', 'MD', 'md', 'VP', 'vp', 'Manager', 'manager'])
            || $user->hasAnyPermission([
                'farmers.view', 'farmers.manage',
                'farmers.view-team', 'farmers.view-all', 'farmers.view-own'
            ]);
    }

    public function view(User $user, Farmer $farmer): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        $visibleIds = DataScope::visibleUserIds('farmers');
        if ($visibleIds === null) {
            return true;
        }

        return $farmer->submitted_by === $user->id
            || $farmer->assignments()
                ->whereIn('employee_id', $visibleIds)
                ->where('is_active', true)
                ->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('farmers.create')
            || $user->hasPermissionTo('farmers.manage')
            || $user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin']);
    }

    public function update(User $user, Farmer $farmer): bool
    {
        if (!$user->hasPermissionTo('farmers.edit')
            && !$user->hasPermissionTo('farmers.manage')
            && !$user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin'])) {
            return false;
        }

        $visibleIds = DataScope::visibleUserIds('farmers');
        if ($visibleIds === null) {
            return true;
        }

        return $farmer->submitted_by === $user->id
            || $farmer->assignments()
                ->whereIn('employee_id', $visibleIds)
                ->where('is_active', true)
                ->exists();
    }

    public function delete(User $user, Farmer $farmer): bool
    {
        return $user->hasPermissionTo('farmers.delete')
            || $user->hasPermissionTo('farmers.manage')
            || $user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin']);
    }

    public function toggleStatus(User $user, Farmer $farmer): bool
    {
        return $user->hasPermissionTo('farmers.toggle-status')
            || $user->hasPermissionTo('farmers.manage')
            || $user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin']);
    }

    public function assign(User $user): bool
    {
        return $user->hasPermissionTo('farmers.assign')
            || $user->hasPermissionTo('farmers.manage')
            || $user->hasRole(['Super Admin', 'Admin', 'admin', 'super_admin']);
    }
}

