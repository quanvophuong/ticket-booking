<?php

namespace App\Services\Contracts;

use App\Models\Ticket;
use Illuminate\Contracts\Pagination\CursorPaginator;

interface TicketServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function listTickets(array $filters = [], int $perPage = 15): CursorPaginator;

    public function getTicketById(int $id): Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTicket(array $data): Ticket;
}
