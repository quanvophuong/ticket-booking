<?php

namespace App\Services\Contracts;

use App\Models\Admin;
use Illuminate\Support\Collection;

interface AdminServiceInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Admin>}
     */
    public function listAdminsForDataTable(array $params): array;

    public function getAdminById(int $id): Admin;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAdmin(array $data): Admin;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAdmin(int $id, array $data, Admin $actor): Admin;

    public function deleteAdmin(int $id, Admin $actor): void;
}
