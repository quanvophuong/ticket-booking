<?php

namespace App\Repositories\Eloquent;

use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

class EloquentTicketRepository implements TicketRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'title' => 'title',
        'price' => 'price',
        'total_stock' => 'total_stock',
        'available_stock' => 'available_stock',
        'sale_start_at' => 'sale_start_at',
        'status' => 'status',
        'created_at' => 'created_at',
    ];

    public function paginateWithCursor(array $filters = [], int $perPage = 15): CursorPaginator
    {
        $query = Ticket::query();
        $status = data_get($filters, 'status');

        if (! blank($status)) {
            $query->where('status', $status);
        }

        if (! empty(data_get($filters, 'on_sale'))) {
            $now = now();
            $query->where('sale_start_at', '<=', $now)
                ->where(function ($subQuery) use ($now): void {
                    $subQuery->whereNull('sale_end_at')
                        ->orWhere('sale_end_at', '>=', $now);
                });
        }

        // Bám sát thứ tự cột trong composite index idx_tickets_status_sale_start_id (status, sale_start_at, id)
        return $query
            ->orderBy('sale_start_at', 'asc')
            ->orderBy('id', 'asc')
            ->cursorPaginate($perPage);
    }

    public function paginateForDataTable(array $params): array
    {
        $baseQuery = Ticket::query();
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)->withCount('orderItems');

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $filteredQuery->where(function ($subQuery) use ($search): void {
                $subQuery->where('title', 'like', "%{$search}%")
                    ->orWhere('venue', 'like', "%{$search}%");
            });
        }

        $status = (string) data_get($params, 'status', '');
        if (! blank($status)) {
            $filteredQuery->where('status', $status);
        }

        $saleFrom = (string) data_get($params, 'sale_from', '');
        $saleTo = (string) data_get($params, 'sale_to', '');
        $dateRange = (string) data_get($params, 'date_range', '');

        if ((blank($saleFrom) || blank($saleTo)) && ! blank($dateRange) && str_contains($dateRange, ' - ')) {
            $parts = explode(' - ', $dateRange, 2);
            $saleFrom = trim((string) data_get($parts, 0, ''));
            $saleTo = trim((string) data_get($parts, 1, ''));
        }

        if (! blank($saleFrom)) {
            $filteredQuery->where('sale_start_at', '>=', $saleFrom.' 00:00:00');
        }

        if (! blank($saleTo)) {
            $filteredQuery->where('sale_start_at', '<=', $saleTo.' 23:59:59');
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

    public function findById(int $id): ?Ticket
    {
        return Ticket::query()
            ->withCount('orderItems')
            ->find($id);
    }

    public function findByIds(array $ids): Collection
    {
        if (empty($ids)) {
            return collect();
        }

        return Ticket::query()
            ->select(['id', 'available_stock', 'status'])
            ->whereIn('id', $ids)
            ->get();
    }

    public function findByIdForUpdate(int $id): ?Ticket
    {
        return Ticket::query()
            ->whereKey($id)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data): Ticket
    {
        $ticket = Ticket::query()->create($data);

        return $ticket->loadCount('orderItems');
    }

    public function update(Ticket $ticket, array $data): Ticket
    {
        $ticket->update($data);

        return $ticket->refresh()->loadCount('orderItems');
    }

    public function delete(Ticket $ticket): void
    {
        $ticket->delete();
    }

    public function deductStock(Ticket $ticket, int $quantity): Ticket
    {
        $remaining = $ticket->available_stock - $quantity;

        $ticket->available_stock = $remaining;
        if ($remaining === 0) {
            $ticket->status = Ticket::STATUS_SOLD_OUT;
        }

        $ticket->save();

        return $ticket;
    }

    public function restoreStock(Ticket $ticket, int $quantity): Ticket
    {
        $restored = min($ticket->total_stock, $ticket->available_stock + $quantity);

        $ticket->available_stock = $restored;
        if ($ticket->status === Ticket::STATUS_SOLD_OUT && $restored > 0) {
            $ticket->status = Ticket::STATUS_PUBLISHED;
        }

        $ticket->save();

        return $ticket;
    }
}
