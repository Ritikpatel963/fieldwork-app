<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class FarmerPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Define Farmer Permissions
        $farmerPermissions = [
            'farmers.view',
            'farmers.view-own',
            'farmers.view-team',
            'farmers.view-all',
            'farmers.manage',
            'farmers.create',
            'farmers.edit',
            'farmers.delete',
            'farmers.toggle-status',
            'farmers.assign',
        ];

        // 3. Create permissions safely (idempotent firstOrCreate)
        foreach ($farmerPermissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // 4. Safely attach to existing roles without touching other permissions
        $superAdmin = Role::where('name', 'Super Admin')->first();
        $superAdmin?->givePermissionTo($farmerPermissions);

        $admin = Role::where('name', 'Admin')->first();
        $admin?->givePermissionTo($farmerPermissions);

        $md = Role::where('name', 'MD')->first();
        $md?->givePermissionTo($farmerPermissions);

        // Managers & VPs get team-scoped view, manage, assignment, edit, and toggle
        $manager = Role::where('name', 'Manager')->first();
        $manager?->givePermissionTo([
            'farmers.view',
            'farmers.view-team',
            'farmers.manage',
            'farmers.assign',
            'farmers.edit',
            'farmers.toggle-status',
        ]);

        $vp = Role::where('name', 'VP')->first();
        $vp?->givePermissionTo([
            'farmers.view',
            'farmers.view-team',
            'farmers.manage',
            'farmers.assign',
            'farmers.edit',
        ]);

        // Field Workers & Employees get view, view-own, create
        $fieldWorker = Role::where('name', 'Field Worker')->first();
        $fieldWorker?->givePermissionTo([
            'farmers.view',
            'farmers.view-own',
            'farmers.create',
        ]);

        $employee = Role::where('name', 'Employee')->first();
        $employee?->givePermissionTo([
            'farmers.view',
            'farmers.view-own',
            'farmers.create',
        ]);

        $this->command?->info('✅ Farmer permissions seeded and assigned successfully.');
    }
}

