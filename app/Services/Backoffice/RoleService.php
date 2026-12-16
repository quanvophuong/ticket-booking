<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use App\Repositories\Contracts\RoleRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\RoleServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleService implements RoleServiceInterface
{
    use HandlesTransactions;

    /**
     * @var array<string, string>
     */
    private const MODULE_LABELS = [
        'users' => 'Users (Customers)',
        'roles' => 'Roles & Permissions',
        'admins' => 'Administrators',
        'tickets' => 'Tickets',
        'orders' => 'Orders',
        'payments' => 'Payments',
        'monitoring' => 'System Monitoring',
    ];

    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly PermissionRepositoryInterface $permissionRepository,
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    public function getPermissionTree(): array
    {
        $permissions = $this->permissionRepository->allForGuard(Admin::GUARD_NAME);
        $grouped = [];

        foreach ($permissions as $permission) {
            $module = (string) data_get($permission, 'module', 'general');

            if (! array_key_exists($module, $grouped)) {
                $grouped[$module] = [
                    'module' => $module,
                    'label' => (string) data_get(self::MODULE_LABELS, $module, ucfirst($module)),
                    'permissions' => [],
                ];
            }

            $grouped[$module]['permissions'][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => (string) data_get($permission, 'display_name', $permission->name),
                'module' => $module,
                'sort_order' => (int) data_get($permission, 'sort_order', 0),
            ];
        }

        return array_values($grouped);
    }

    public function listRolesForDataTable(array $params): array
    {
        return $this->roleRepository->paginateForDataTable($params);
    }

    public function listAllRoles(): Collection
    {
        return $this->roleRepository->allForGuard(Admin::GUARD_NAME);
    }

    public function getRoleById(int $id): Role
    {
        $role = $this->roleRepository->findByIdForGuard($id, Admin::GUARD_NAME);

        if (empty($role)) {
            throw (new ModelNotFoundException)->setModel(Role::class, [$id]);
        }

        return $role;
    }

    public function createRole(array $data): Role
    {
        $permissions = array_values(array_unique(array_filter(
            (array) data_get($data, 'permissions', []),
            static fn ($name): bool => ! blank($name),
        )));

        $role = $this->executeInTransaction(
            callback: function () use ($data, $permissions): Role {
                $created = $this->roleRepository->create([
                    'name' => (string) data_get($data, 'name', ''),
                    'guard_name' => Admin::GUARD_NAME,
                    'description' => data_get($data, 'description'),
                    'is_system' => false,
                ]);

                return $this->roleRepository->syncPermissions($created, $permissions);
            },
            operation: 'backoffice.roles.create',
            context: ['name' => data_get($data, 'name')],
        );

        $this->permissionRegistrar->forgetCachedPermissions();

        return $role;
    }

    public function updateRole(int $id, array $data): Role
    {
        $role = $this->getRoleById($id);
        $isSystemRole = (bool) data_get($role, 'is_system', false) || $role->name === Admin::ROLE_SUPER_ADMIN;
        $requestedName = (string) data_get($data, 'name', $role->name);

        if ($isSystemRole && $requestedName !== $role->name) {
            throw new ApiProblemException(
                detail: "The system role '{$role->name}' cannot be renamed.",
                status: 409,
                title: 'System Role Protected',
                type: 'system-role-protected',
                errorCode: 'SYSTEM_ROLE_PROTECTED',
            );
        }

        $permissions = data_get($data, 'permissions');

        $updated = $this->executeInTransaction(
            callback: function () use ($role, $data, $requestedName, $isSystemRole, $permissions): Role {
                $this->roleRepository->update($role, [
                    'name' => $requestedName,
                    'description' => data_get($data, 'description', $role->description),
                ]);

                if (! $isSystemRole && is_array($permissions)) {
                    $cleanPermissions = array_values(array_unique(array_filter(
                        $permissions,
                        static fn ($name): bool => ! blank($name),
                    )));
                    $this->roleRepository->syncPermissions($role, $cleanPermissions);
                }

                return $this->getRoleById($role->id);
            },
            operation: 'backoffice.roles.update',
            context: ['role_id' => $role->id, 'name' => $requestedName],
        );

        $this->permissionRegistrar->forgetCachedPermissions();

        return $updated;
    }

    public function deleteRole(int $id): void
    {
        $role = $this->getRoleById($id);
        $isSystemRole = (bool) data_get($role, 'is_system', false) || $role->name === Admin::ROLE_SUPER_ADMIN;

        if ($isSystemRole) {
            throw new ApiProblemException(
                detail: "The system role '{$role->name}' cannot be deleted.",
                status: 409,
                title: 'System Role Protected',
                type: 'system-role-protected',
                errorCode: 'SYSTEM_ROLE_PROTECTED',
            );
        }

        $this->executeInTransaction(
            callback: function () use ($role): void {
                $this->roleRepository->delete($role);
            },
            operation: 'backoffice.roles.delete',
            context: ['role_id' => $role->id, 'name' => $role->name],
        );

        $this->permissionRegistrar->forgetCachedPermissions();
    }
}
