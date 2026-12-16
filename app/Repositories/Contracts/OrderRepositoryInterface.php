<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

interface OrderRepositoryInterface
{
    public function findByIdForUser(int $orderId, int $userId): ?Order;

    public function findByIdWithRelations(int $id): ?Order;

    public function findByIdForUpdate(int $id): ?Order;

    public function findByIdempotencyKey(string $idempotencyKey): ?Order;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForUserWithCursor(int $userId, array $filters = [], int $perPage = 15): CursorPaginator;

    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Order>}
     */
    public function paginateForDataTable(array $params): array;

    /**
     * @param  array<string, mixed>  $orderData
     * @param  array<int, array<string, mixed>>  $itemsData
     * @param  array<string, mixed>  $paymentData
     */
    public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data): Order;

    public function delete(Order $order): void;
}
