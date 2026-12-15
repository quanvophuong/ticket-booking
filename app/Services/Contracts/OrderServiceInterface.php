<?php

namespace App\Services\Contracts;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;

interface OrderServiceInterface
{
    /**
     * @param  array<int, array{ticket_id: int, quantity: int}>  $items
     */
    public function placeOrder(
        User $user,
        array $items,
        ?string $idempotencyKey = null,
        string $paymentMethod = 'bank_transfer',
    ): Order;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listUserOrders(User $user, array $filters = [], int $perPage = 15): CursorPaginator;

    public function getUserOrder(User $user, int $orderId): Order;
}
