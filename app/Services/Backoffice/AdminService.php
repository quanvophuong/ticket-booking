<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\AdminServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Spatie\Permission\PermissionRegistrar;

class AdminService implements AdminServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    public function listAdminsForDataTable(array $params): array
    {
        return $this->adminRepository->paginateForDataTable($params);
    }

    public function getAdminById(int $id): Admin
    {
        $admin = $this->adminRepository->findById($id);

        if (empty($admin)) {
            throw (new ModelNotFoundException)->setModel(Admin::class, [$id]);
        }

        return $admin;
    }

    public function createAdmin(array $data): Admin
    {
        $roles = array_values(array_unique(array_filter(
            (array) data_get($data, 'roles', []),
            static fn ($name): bool => ! blank($name),
        )));

        $admin = $this->executeInTransaction(
            callback: function () use ($data, $roles): Admin {
                $created = $this->adminRepository->create([
                    'name' => (string) data_get($data, 'name', ''),
                    'email' => (string) data_get($data, 'email', ''),
                    'password' => (string) data_get($data, 'password', ''),
                    'is_active' => (bool) data_get($data, 'is_active', true),
                ]);

                return $this->adminRepository->syncRoles($created, $roles);
            },
            operation: 'backoffice.admins.create',
            context: ['email' => data_get($data, 'email')],
        );

        $this->permissionRegistrar->forgetCachedPermissions();

        return $admin;
    }

    public function updateAdmin(int $id, array $data, Admin $actor): Admin
    {
        $admin = $this->getAdminById($id);
        $wasActiveSuperAdmin = $admin->is_active && $admin->isSuperAdmin();

        $nextActive = array_key_exists('is_active', $data)
            ? (bool) data_get($data, 'is_active', true)
            : (bool) $admin->is_active;

        $requestedRoles = data_get($data, 'roles');
        $nextRoles = is_array($requestedRoles)
            ? array_values(array_unique(array_filter($requestedRoles, static fn ($name): bool => ! blank($name))))
            : $admin->roles->pluck('name')->values()->all();

        if ($actor->id === $admin->id && ! $nextActive) {
            throw new ApiProblemException(
                detail: 'You cannot deactivate your own currently signed-in administrator account.',
                status: 409,
                title: 'Self Deactivation Forbidden',
                type: 'self-deactivation-forbidden',
                errorCode: 'SELF_DEACTIVATION_FORBIDDEN',
            );
        }

        $willBeActiveSuperAdmin = $nextActive && in_array(Admin::ROLE_SUPER_ADMIN, $nextRoles, true);

        if ($wasActiveSuperAdmin && ! $willBeActiveSuperAdmin) {
            $otherSuperAdmins = $this->adminRepository->countOtherActiveSuperAdmins($admin->id);

            if ($otherSuperAdmins === 0) {
                throw new ApiProblemException(
                    detail: 'Cannot deactivate or remove Super Admin role from the last active Super Admin account.',
                    status: 409,
                    title: 'Last Super Admin Protected',
                    type: 'last-super-admin-protected',
                    errorCode: 'LAST_SUPER_ADMIN_PROTECTED',
                );
            }
        }

        $updated = $this->executeInTransaction(
            callback: function () use ($admin, $data, $nextActive, $requestedRoles, $nextRoles): Admin {
                $payload = [
                    'name' => (string) data_get($data, 'name', $admin->name),
                    'email' => (string) data_get($data, 'email', $admin->email),
                    'is_active' => $nextActive,
                ];

                $password = (string) data_get($data, 'password', '');
                if (! blank($password)) {
                    $payload['password'] = $password;
                }

                $updatedAdmin = $this->adminRepository->update($admin, $payload);

                if (is_array($requestedRoles)) {
                    $updatedAdmin = $this->adminRepository->syncRoles($updatedAdmin, $nextRoles);
                }

                if (! $nextActive) {
                    $updatedAdmin->tokens()->delete();
                }

                return $updatedAdmin;
            },
            operation: 'backoffice.admins.update',
            context: ['admin_id' => $admin->id, 'actor_id' => $actor->id],
        );

        $this->permissionRegistrar->forgetCachedPermissions();

        return $updated;
    }

    public function deleteAdmin(int $id, Admin $actor): void
    {
        $admin = $this->getAdminById($id);

        if ($actor->id === $admin->id) {
            throw new ApiProblemException(
                detail: 'You cannot delete your own currently signed-in administrator account.',
                status: 409,
                title: 'Self Deletion Forbidden',
                type: 'self-deletion-forbidden',
                errorCode: 'SELF_DELETION_FORBIDDEN',
            );
        }

        if ($admin->is_active && $admin->isSuperAdmin()) {
            $otherSuperAdmins = $this->adminRepository->countOtherActiveSuperAdmins($admin->id);

            if ($otherSuperAdmins === 0) {
                throw new ApiProblemException(
                    detail: 'Cannot delete the last active Super Admin account.',
                    status: 409,
                    title: 'Last Super Admin Protected',
                    type: 'last-super-admin-protected',
                    errorCode: 'LAST_SUPER_ADMIN_PROTECTED',
                );
            }
        }

        $this->executeInTransaction(
            callback: function () use ($admin): void {
                $admin->tokens()->delete();
                $this->adminRepository->delete($admin);
            },
            operation: 'backoffice.admins.delete',
            context: ['admin_id' => $admin->id, 'actor_id' => $actor->id],
        );

        $this->permissionRegistrar->forgetCachedPermissions();
    }
}
