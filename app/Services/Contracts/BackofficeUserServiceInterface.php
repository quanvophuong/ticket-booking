<?php

namespace App\Services\Contracts;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

interface BackofficeUserServiceInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, User>}
     */
    public function listUsersForDataTable(array $params): array;

    public function getUserById(int $id): User;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createUser(array $data): User;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateUser(int $id, array $data): User;

    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Order>}
     */
    public function listUserOrdersForDataTable(int $userId, array $params): array;

    public function deleteUser(int $id): void;
}
