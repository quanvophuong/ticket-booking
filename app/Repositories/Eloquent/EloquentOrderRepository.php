<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Cache;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    private const RECORDS_TOTAL_CACHE_KEY = 'backoffice:orders:records_total';

    private const RECORDS_TOTAL_TTL_SECONDS = 30;

    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'orders.id',
        'user_id' => 'orders.user_id',
        'total_amount' => 'orders.total_amount',
        'status' => 'orders.status',
        'created_at' => 'orders.created_at',
    ];

    public function findByIdForUser(int $orderId, int $userId): ?Order
    {
        return Order::query()
            ->with(['items.ticket', 'payments'])
            ->where('user_id', $userId)
            ->find($orderId);
    }

    public function findByIdWithRelations(int $id): ?Order
    {
        return Order::query()
            ->with(['user', 'items.ticket', 'payments'])
            ->find($id);
    }

    public function findByIdForUpdate(int $id): ?Order
    {
        return Order::query()
            ->with(['items', 'payments'])
            ->whereKey($id)
            ->lockForUpdate()
            ->first();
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

    public function paginateForDataTable(array $params): array
    {
        $recordsTotal = (int) Cache::remember(
            self::RECORDS_TOTAL_CACHE_KEY,
            self::RECORDS_TOTAL_TTL_SECONDS,
            static fn (): int => Order::query()->count(),
        );

        $filteredQuery = Order::query()
            ->select('orders.*')
            ->with(['user', 'items.ticket', 'payments']);
        $hasFilters = false;

        $search = trim((string) data_get($params, 'search', ''));
        if (! blank($search)) {
            $hasFilters = true;
            if (is_numeric($search)) {
                $filteredQuery->where('orders.id', (int) $search);
            } else {
                $prefix = $search.'%';
                $filteredQuery
                    ->leftJoin('users', 'users.id', '=', 'orders.user_id')
                    ->where(function ($subQuery) use ($prefix): void {
                        $subQuery->where('orders.idempotency_key', 'like', $prefix)
                            ->orWhere('users.name', 'like', $prefix)
                            ->orWhere('users.email', 'like', $prefix);
                    });
            }
        }

        $status = (string) data_get($params, 'status', '');
        if (! blank($status)) {
            $hasFilters = true;
            $filteredQuery->where('orders.status', $status);
        }

        $userId = data_get($params, 'user_id');
        if (! blank($userId)) {
            $hasFilters = true;
            $filteredQuery->where('orders.user_id', (int) $userId);
        }

        $createdFrom = (string) data_get($params, 'created_from', '');
        $createdTo = (string) data_get($params, 'created_to', '');
        $dateRange = (string) data_get($params, 'date_range', '');

        if ((blank($createdFrom) || blank($createdTo)) && ! blank($dateRange) && str_contains($dateRange, ' - ')) {
            $parts = explode(' - ', $dateRange, 2);
            $createdFrom = trim((string) data_get($parts, 0, ''));
            $createdTo = trim((string) data_get($parts, 1, ''));
        }

        if (! blank($createdFrom)) {
            $hasFilters = true;
            $filteredQuery->where('orders.created_at', '>=', $createdFrom.' 00:00:00');
        }

        if (! blank($createdTo)) {
            $hasFilters = true;
            $filteredQuery->where('orders.created_at', '<=', $createdTo.' 23:59:59');
        }

        $recordsFiltered = $hasFilters
            ? (clone $filteredQuery)->count()
            : $recordsTotal;

        $requestedSort = (string) data_get($params, 'sort_by', 'id');
        $sortColumn = (string) data_get(self::SORTABLE_COLUMNS, $requestedSort, 'orders.id');
        $sortDir = strtolower((string) data_get($params, 'sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $start = max(0, (int) data_get($params, 'start', 0));
        $length = max(1, min((int) data_get($params, 'length', 15), 100));

        $items = $filteredQuery
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('orders.id', 'desc')
            ->skip($start)
            ->take($length)
            ->get();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'items' => $items,
        ];
    }

    public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order
    {
        $order = Order::query()->create($orderData);
        $order->items()->createMany($itemsData);
        $order->payments()->create($paymentData);

        Cache::forget(self::RECORDS_TOTAL_CACHE_KEY);

        return $order->load(['items.ticket', 'payments']);
    }

    public function update(Order $order, array $data): Order
    {
        $order->update($data);

        return $order->refresh()->load(['user', 'items.ticket', 'payments']);
    }

    public function delete(Order $order): void
    {
        $order->payments()->delete();
        $order->items()->delete();
        $order->delete();

        Cache::forget(self::RECORDS_TOTAL_CACHE_KEY);
    }
}
