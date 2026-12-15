<?php

namespace App\Repositories\Eloquent;

use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;

class EloquentTicketRepository implements TicketRepositoryInterface
{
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

    public function findById(int $id): ?Ticket
    {
        return Ticket::query()->find($id);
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
        return Ticket::query()->create($data);
    }

    public function update(Ticket $ticket, array $data): Ticket
    {
        $ticket->update($data);

        return $ticket->refresh();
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
}
