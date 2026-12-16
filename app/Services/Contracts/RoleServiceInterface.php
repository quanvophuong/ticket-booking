<?php

namespace App\Services\Contracts;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

interface RoleServiceInterface
{
    /**
     * Build hierarchical Permission Tree grouped by module for guard 'admin'.
     *
     * @return array<int, array{module: string, label: string, permissions: array<int, array<string, mixed>>}>
     */
    public function getPermissionTree(): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Role>}
     */
    public function listRolesForDataTable(array $params): array;

    /**
     * @return Collection<int, Role>
     */
    public function listAllRoles(): Collection;

    public function getRoleById(int $id): Role;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRole(array $data): Role;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRole(int $id, array $data): Role;

    public function deleteRole(int $id): void;
}
