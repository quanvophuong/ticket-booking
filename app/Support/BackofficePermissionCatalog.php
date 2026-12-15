<?php

namespace App\Support;

final class BackofficePermissionCatalog
{
    /**
     * Full catalog of 32 Backoffice permissions across 7 modules (guard_name = 'admin').
     *
     * @return array<int, array{name: string, module: string, display_name: string, sort_order: int}>
     */
    public static function all(): array
    {
        return [
            // Users (Customers) - 5 permissions
            ['name' => 'users.view_list', 'module' => 'users', 'display_name' => 'View User List', 'sort_order' => 101],
            ['name' => 'users.view_detail', 'module' => 'users', 'display_name' => 'View User Detail', 'sort_order' => 102],
            ['name' => 'users.create', 'module' => 'users', 'display_name' => 'Create User', 'sort_order' => 103],
            ['name' => 'users.update', 'module' => 'users', 'display_name' => 'Update User', 'sort_order' => 104],
            ['name' => 'users.delete', 'module' => 'users', 'display_name' => 'Delete User', 'sort_order' => 105],

            // Roles - 5 permissions
            ['name' => 'roles.view_list', 'module' => 'roles', 'display_name' => 'View Role List', 'sort_order' => 201],
            ['name' => 'roles.view_detail', 'module' => 'roles', 'display_name' => 'View Role Detail', 'sort_order' => 202],
            ['name' => 'roles.create', 'module' => 'roles', 'display_name' => 'Create Role', 'sort_order' => 203],
            ['name' => 'roles.update', 'module' => 'roles', 'display_name' => 'Update Role', 'sort_order' => 204],
            ['name' => 'roles.delete', 'module' => 'roles', 'display_name' => 'Delete Role', 'sort_order' => 205],

            // Admins - 5 permissions
            ['name' => 'admins.view_list', 'module' => 'admins', 'display_name' => 'View Admin List', 'sort_order' => 301],
            ['name' => 'admins.view_detail', 'module' => 'admins', 'display_name' => 'View Admin Detail', 'sort_order' => 302],
            ['name' => 'admins.create', 'module' => 'admins', 'display_name' => 'Create Admin', 'sort_order' => 303],
            ['name' => 'admins.update', 'module' => 'admins', 'display_name' => 'Update Admin', 'sort_order' => 304],
            ['name' => 'admins.delete', 'module' => 'admins', 'display_name' => 'Delete Admin', 'sort_order' => 305],

            // Tickets - 5 permissions
            ['name' => 'tickets.view_list', 'module' => 'tickets', 'display_name' => 'View Ticket List', 'sort_order' => 401],
            ['name' => 'tickets.view_detail', 'module' => 'tickets', 'display_name' => 'View Ticket Detail', 'sort_order' => 402],
            ['name' => 'tickets.create', 'module' => 'tickets', 'display_name' => 'Create Ticket', 'sort_order' => 403],
            ['name' => 'tickets.update', 'module' => 'tickets', 'display_name' => 'Update Ticket', 'sort_order' => 404],
            ['name' => 'tickets.delete', 'module' => 'tickets', 'display_name' => 'Delete Ticket', 'sort_order' => 405],

            // Orders - 5 permissions
            ['name' => 'orders.view_list', 'module' => 'orders', 'display_name' => 'View Order List', 'sort_order' => 501],
            ['name' => 'orders.view_detail', 'module' => 'orders', 'display_name' => 'View Order Detail', 'sort_order' => 502],
            ['name' => 'orders.create', 'module' => 'orders', 'display_name' => 'Create Order', 'sort_order' => 503],
            ['name' => 'orders.update', 'module' => 'orders', 'display_name' => 'Update Order', 'sort_order' => 504],
            ['name' => 'orders.delete', 'module' => 'orders', 'display_name' => 'Delete Order', 'sort_order' => 505],

            // Payments - 5 permissions
            ['name' => 'payments.view_list', 'module' => 'payments', 'display_name' => 'View Payment List', 'sort_order' => 601],
            ['name' => 'payments.view_detail', 'module' => 'payments', 'display_name' => 'View Payment Detail', 'sort_order' => 602],
            ['name' => 'payments.create', 'module' => 'payments', 'display_name' => 'Create Payment', 'sort_order' => 603],
            ['name' => 'payments.update', 'module' => 'payments', 'display_name' => 'Update Payment', 'sort_order' => 604],
            ['name' => 'payments.delete', 'module' => 'payments', 'display_name' => 'Delete Payment', 'sort_order' => 605],

            // System Monitoring - 2 permissions (Super Admin only)
            ['name' => 'monitoring.view_telescope', 'module' => 'monitoring', 'display_name' => 'Access Laravel Telescope', 'sort_order' => 701],
            ['name' => 'monitoring.view_totem', 'module' => 'monitoring', 'display_name' => 'Access Scheduler / Totem', 'sort_order' => 702],
        ];
    }

    /**
     * All permission names in catalog order.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_values(array_map(
            static fn (array $item): string => (string) data_get($item, 'name', ''),
            self::all(),
        ));
    }

    /**
     * Default 20 operational permissions assigned to the standard Admin role.
     *
     * @return array<int, string>
     */
    public static function defaultOperatorPermissions(): array
    {
        $operatorModules = ['users', 'tickets', 'orders', 'payments'];

        return array_values(array_map(
            static fn (array $item): string => (string) data_get($item, 'name', ''),
            array_filter(
                self::all(),
                static fn (array $item): bool => in_array(data_get($item, 'module'), $operatorModules, true),
            ),
        ));
    }
}
