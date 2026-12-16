<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;

class EloquentUserRepository implements UserRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'name' => 'name',
        'email' => 'email',
        'role' => 'role',
        'email_verified_at' => 'email_verified_at',
        'orders_count' => 'orders_count',
        'created_at' => 'created_at',
    ];

    public function paginateForDataTable(array $params): array
    {
        $baseQuery = User::query();
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)->withCount('orders');

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $filteredQuery->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $role = (string) data_get($params, 'role', '');
        if (! blank($role)) {
            $filteredQuery->where('role', $role);
        }

        $verified = data_get($params, 'verified');
        if (! blank($verified)) {
            if (filter_var($verified, FILTER_VALIDATE_BOOLEAN)) {
                $filteredQuery->whereNotNull('email_verified_at');
            } else {
                $filteredQuery->whereNull('email_verified_at');
            }
        }

        $recordsFiltered = (clone $filteredQuery)->count();

        $requestedSort = (string) data_get($params, 'sort_by', 'id');
        $sortColumn = (string) data_get(self::SORTABLE_COLUMNS, $requestedSort, 'id');
        $sortDir = strtolower((string) data_get($params, 'sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $start = max(0, (int) data_get($params, 'start', 0));
        $length = max(1, min((int) data_get($params, 'length', 15), 100));

        $items = $filteredQuery
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('id', 'asc')
            ->skip($start)
            ->take($length)
            ->get();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'items' => $items,
        ];
    }

    public function findById(int $id): ?User
    {
        return User::query()
            ->withCount('orders')
            ->find($id);
    }

    public function create(array $data): User
    {
        $user = User::query()->create($data);

        return $user->loadCount('orders');
    }

    public function update(User $user, array $data): User
    {
        $user->update($data);

        return $user->refresh()->loadCount('orders');
    }

    public function delete(User $user): void
    {
        $user->delete();
    }

    public function paginateOrdersForUser(int $userId, array $params): array
    {
        $baseQuery = Order::query()->where('user_id', $userId);
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)
            ->with(['items.ticket', 'payments']);

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $filteredQuery->where(function ($subQuery) use ($search): void {
                if (is_numeric($search)) {
                    $subQuery->where('id', (int) $search)
                        ->orWhere('idempotency_key', 'like', "%{$search}%");
                } else {
                    $subQuery->where('idempotency_key', 'like', "%{$search}%");
                }
            });
        }

        $status = (string) data_get($params, 'status', '');
        if (! blank($status)) {
            $filteredQuery->where('status', $status);
        }

        $recordsFiltered = (clone $filteredQuery)->count();

        $orderSortable = [
            'id' => 'id',
            'total_amount' => 'total_amount',
            'status' => 'status',
            'created_at' => 'created_at',
        ];
        $requestedSort = (string) data_get($params, 'sort_by', 'created_at');
        $sortColumn = (string) data_get($orderSortable, $requestedSort, 'created_at');
        $sortDir = strtolower((string) data_get($params, 'sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $start = max(0, (int) data_get($params, 'start', 0));
        $length = max(1, min((int) data_get($params, 'length', 10), 100));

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
}
