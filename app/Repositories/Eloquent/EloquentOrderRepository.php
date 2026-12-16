<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'user_id' => 'user_id',
        'total_amount' => 'total_amount',
        'status' => 'status',
        'created_at' => 'created_at',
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
        $recordsTotal = Order::query()->count();

        $filteredQuery = Order::query()->with(['user', 'items.ticket', 'payments']);
        $hasFilters = false;

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $hasFilters = true;
            $filteredQuery->where(function ($subQuery) use ($search): void {
                if (is_numeric($search)) {
                    $subQuery->where('id', (int) $search)
                        ->orWhere('idempotency_key', 'like', "%{$search}%");
                } else {
                    $subQuery->where('idempotency_key', 'like', "%{$search}%");
                }

                $subQuery->orWhereHas('user', function ($userQuery) use ($search): void {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }

        $status = (string) data_get($params, 'status', '');
        if (! blank($status)) {
            $hasFilters = true;
            $filteredQuery->where('status', $status);
        }

        $userId = data_get($params, 'user_id');
        if (! blank($userId)) {
            $hasFilters = true;
            $filteredQuery->where('user_id', (int) $userId);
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
            $filteredQuery->where('created_at', '>=', $createdFrom.' 00:00:00');
        }

        if (! blank($createdTo)) {
            $hasFilters = true;
            $filteredQuery->where('created_at', '<=', $createdTo.' 23:59:59');
        }

        $recordsFiltered = $hasFilters
            ? (clone $filteredQuery)->count()
            : $recordsTotal;

        $requestedSort = (string) data_get($params, 'sort_by', 'id');
        $sortColumn = (string) data_get(self::SORTABLE_COLUMNS, $requestedSort, 'id');
        $sortDir = strtolower((string) data_get($params, 'sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $start = max(0, (int) data_get($params, 'start', 0));
        $length = max(1, min((int) data_get($params, 'length', 15), 100));

        $items = $filteredQuery
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('id', 'desc')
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

        return $order->load(['user', 'items.ticket', 'payments']);
    }

    public function update(Order $order, array $data): Order
    {
        $order->update($data);

        return $order->refresh()->load(['user', 'items.ticket', 'payments']);
    }

    public function delete(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $order->payments()->delete();
            $order->items()->delete();
            $order->delete();
        });
    }
}
