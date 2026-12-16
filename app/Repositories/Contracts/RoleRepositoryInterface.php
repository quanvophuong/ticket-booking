<?php

namespace App\Repositories\Contracts;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

interface RoleRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Role>}
     */
    public function paginateForDataTable(array $params): array;

    /**
     * @return Collection<int, Role>
     */
    public function allForGuard(string $guardName = 'admin'): Collection;

    public function findByIdForGuard(int $id, string $guardName = 'admin'): ?Role;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Role;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role;

    public function delete(Role $role): void;

    /**
     * @param  array<int, string>  $permissionNames
     */
    public function syncPermissions(Role $role, array $permissionNames): Role;
}
