<?php

namespace App\Repositories\Contracts;

use App\Models\Ticket;
use Illuminate\Contracts\Pagination\CursorPaginator;

interface TicketRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateWithCursor(array $filters = [], int $perPage = 15): CursorPaginator;

    public function findById(int $id): ?Ticket;

    public function findByIdForUpdate(int $id): ?Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data): Ticket;

    public function deductStock(Ticket $ticket, int $quantity): Ticket;
}
