<?php

namespace App\Repositories\Eloquent;

use App\Models\Payment;
use App\Repositories\Contracts\PaymentRepositoryInterface;

class EloquentPaymentRepository implements PaymentRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'order_id' => 'order_id',
        'payment_method' => 'payment_method',
        'amount' => 'amount',
        'status' => 'status',
        'paid_at' => 'paid_at',
        'created_at' => 'created_at',
    ];

    public function paginateForDataTable(array $params): array
    {
        $recordsTotal = Payment::query()->count();

        $filteredQuery = Payment::query()->with(['order.user']);
        $hasFilters = false;

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $hasFilters = true;
            $filteredQuery->where(function ($subQuery) use ($search): void {
                if (is_numeric($search)) {
                    $subQuery->where('id', (int) $search)
                        ->orWhere('order_id', (int) $search)
                        ->orWhere('transaction_ref', 'like', "%{$search}%");
                } else {
                    $subQuery->where('transaction_ref', 'like', "%{$search}%");
                }

                $subQuery->orWhereHas('order.user', function ($userQuery) use ($search): void {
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

        $paymentMethod = (string) data_get($params, 'payment_method', '');
        if (! blank($paymentMethod)) {
            $hasFilters = true;
            $filteredQuery->where('payment_method', $paymentMethod);
        }

        $orderId = data_get($params, 'order_id');
        if (! blank($orderId)) {
            $hasFilters = true;
            $filteredQuery->where('order_id', (int) $orderId);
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

    public function findById(int $id): ?Payment
    {
        return Payment::query()
            ->with(['order.user'])
            ->find($id);
    }

    public function findByIdForUpdate(int $id): ?Payment
    {
        return Payment::query()
            ->with(['order'])
            ->whereKey($id)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data): Payment
    {
        $payment = Payment::query()->create($data);

        return $payment->load(['order.user']);
    }

    public function update(Payment $payment, array $data): Payment
    {
        $payment->update($data);

        return $payment->refresh()->load(['order.user']);
    }

    public function delete(Payment $payment): void
    {
        $payment->delete();
    }
}
