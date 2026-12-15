<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use Illuminate\Contracts\Pagination\CursorPaginator;

interface OrderRepositoryInterface
{
    public function findByIdForUser(int $orderId, int $userId): ?Order;

    public function findByIdempotencyKey(string $idempotencyKey): ?Order;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForUserWithCursor(int $userId, array $filters = [], int $perPage = 15): CursorPaginator;

    /**
     * @param  array<string, mixed>  $orderData
     * @param  array<int, array<string, mixed>>  $itemsData
     * @param  array<string, mixed>  $paymentData
     */
    public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order;
}
