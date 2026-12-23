<?php

namespace App\Repositories\Contracts;

use App\Models\Ticket;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

interface TicketRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateWithCursor(array $filters = [], int $perPage = 15): CursorPaginator;

    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Ticket>}
     */
    public function paginateForDataTable(array $params): array;

    public function findById(int $id): ?Ticket;

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Ticket>
     */
    public function findByIds(array $ids): Collection;

    public function findByIdForUpdate(int $id): ?Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Ticket $ticket, array $data): Ticket;

    public function delete(Ticket $ticket): void;

    public function deductStock(Ticket $ticket, int $quantity): Ticket;

    public function restoreStock(Ticket $ticket, int $quantity): Ticket;
}
