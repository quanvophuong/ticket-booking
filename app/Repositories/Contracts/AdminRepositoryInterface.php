<?php

namespace App\Repositories\Contracts;

use App\Models\Admin;
use Illuminate\Support\Collection;

interface AdminRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Admin>}
     */
    public function paginateForDataTable(array $params): array;

    public function findById(int $id): ?Admin;

    public function findByEmail(string $email): ?Admin;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Admin;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Admin $admin, array $data): Admin;

    public function delete(Admin $admin): void;

    /**
     * @param  array<int, string>  $roleNames
     */
    public function syncRoles(Admin $admin, array $roleNames): Admin;

    public function countOtherActiveSuperAdmins(int $excludeAdminId): int;

    public function touchLastLogin(Admin $admin): Admin;
}
