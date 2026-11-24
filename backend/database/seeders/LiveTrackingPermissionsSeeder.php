<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class LiveTrackingPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Define Tracking Permissions
        $trackingPermissions = [
            'tracking.view',
            'tracking.view-own',
            'tracking.view-team',
            'tracking.view-all',
        ];

        // 3. Create permissions safely (idempotent firstOrCreate)
        foreach ($trackingPermissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // 4. Safely attach to existing roles without overwriting other permissions
        $superAdmin = Role::where('name', 'Super Admin')->first();
        $superAdmin?->givePermissionTo($trackingPermissions);

        $admin = Role::where('name', 'Admin')->first();
        $admin?->givePermissionTo(['tracking.view', 'tracking.view-all']);

        $md = Role::where('name', 'MD')->first();
        $md?->givePermissionTo(['tracking.view', 'tracking.view-all']);

        $manager = Role::where('name', 'Manager')->first();
        $manager?->givePermissionTo(['tracking.view', 'tracking.view-team']);

        $vp = Role::where('name', 'VP')->first();
        $vp?->givePermissionTo(['tracking.view', 'tracking.view-team']);

        $employee = Role::where('name', 'Employee')->first();
        $employee?->givePermissionTo(['tracking.view', 'tracking.view-own']);

        $fieldWorker = Role::where('name', 'Field Worker')->first();
        $fieldWorker?->givePermissionTo(['tracking.view', 'tracking.view-own']);

        // Refresh cache
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command->info('✅ Live tracking permissions seeded successfully!');
    }
}
