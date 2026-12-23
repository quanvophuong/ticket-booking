<?php

namespace App\Services\Contracts;

use App\Models\Order;

interface OrderStockCoordinatorInterface
{
    /**
     * Normalize, aggregate duplicate ticket IDs, sort ascending, and reject empty item lists.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, int> Map of [ticket_id => quantity]
     */
    public function normalizeItems(array $items): array;

    /**
     * Group an existing order's items into a sorted [ticket_id => quantity] map.
     *
     * @return array<int, int>
     */
    public function groupOrderItems(Order $order): array;

    /**
     * Restore stock in MySQL for all items in an order (pessimistic lock ordered by ticket_id).
     *
     * @return array<int, int> Restored [ticket_id => quantity] map
     */
    public function restoreInDb(Order $order): array;

    /**
     * Re-deduct stock in MySQL when reactivating a cancelled/expired order.
     *
     * @return array<int, int> Deducted [ticket_id => quantity] map
     */
    public function deductInDb(Order $order): array;

    /**
     * Apply a relative stock delta (+restore / -deduct) to Redis and invalidate ticket caches.
     *
     * @param  array<int, int>  $quantitiesByTicket
     */
    public function syncDeltaAndInvalidateCaches(array $quantitiesByTicket, bool $isRestore, bool $forceListInvalidation = false): void;

    /**
     * Safely compensate a prior Redis deduction without masking the original exception if Redis fails.
     *
     * @param  array<int, int>  $quantitiesByTicket
     * @param  array<string, mixed>  $context
     */
    public function compensateRedisDeduction(array $quantitiesByTicket, array $context = []): void;

    /**
     * Invalidate ticket detail cache and conditionally invalidate list cache if any ticket sold out.
     *
     * @param  array<int, int>  $ticketIds
     */
    public function invalidateCachesAfterPurchase(array $ticketIds, bool $anySoldOut): void;
}
