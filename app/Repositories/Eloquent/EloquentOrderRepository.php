<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function findByIdForUser(int $orderId, int $userId): ?Order
    {
        return Order::query()
            ->with(['items.ticket', 'payments'])
            ->where('user_id', $userId)
            ->find($orderId);
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?Order
    {
        return Order::query()
            ->with(['items.ticket', 'payments'])
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    public function paginateForUserWithCursor(int $userId, array $filters = [], int $perPage = 15): CursorPaginator
    {
        $query = Order::query()
            ->with(['items.ticket', 'payments'])
            ->where('user_id', $userId);

        $status = data_get($filters, 'status');
        if (! blank($status)) {
            $query->where('status', $status);
        }

        // Bám sát composite index idx_orders_user_status_created (user_id, status, created_at)
        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order
    {
        $order = Order::query()->create($orderData);
        $order->items()->createMany($itemsData);
        $order->payments()->create($paymentData);

        return $order->load(['items.ticket', 'payments']);
    }
}
