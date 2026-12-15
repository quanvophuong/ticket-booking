<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Support\BackofficePermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BackofficePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (BackofficePermissionCatalog::all() as $definition) {
            Permission::query()->updateOrCreate(
                [
                    'name' => (string) data_get($definition, 'name', ''),
                    'guard_name' => Admin::GUARD_NAME,
                ],
                [
                    'module' => (string) data_get($definition, 'module', 'general'),
                    'display_name' => (string) data_get($definition, 'display_name', ''),
                    'sort_order' => (int) data_get($definition, 'sort_order', 0),
                ],
            );
        }

        $superAdminRole = Role::query()->updateOrCreate(
            [
                'name' => Admin::ROLE_SUPER_ADMIN,
                'guard_name' => Admin::GUARD_NAME,
            ],
            [
                'description' => 'Full platform access including RBAC, Telescope & Scheduler monitoring.',
                'is_system' => true,
            ],
        );

        $superAdminRole->syncPermissions(BackofficePermissionCatalog::names());

        $operatorRole = Role::query()->updateOrCreate(
            [
                'name' => Admin::ROLE_ADMIN,
                'guard_name' => Admin::GUARD_NAME,
            ],
            [
                'description' => 'Standard operations administrator for Users, Tickets, Orders & Payments.',
                'is_system' => false,
            ],
        );

        $operatorRole->syncPermissions(BackofficePermissionCatalog::defaultOperatorPermissions());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
