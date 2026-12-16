<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

interface UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, User>}
     */
    public function paginateForDataTable(array $params): array;

    public function findById(int $id): ?User;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User;

    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Order>}
     */
    public function paginateOrdersForUser(int $userId, array $params): array;

    public function delete(User $user): void;
}
