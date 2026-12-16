<?php

namespace App\Services\Contracts;

use App\Models\Ticket;
use Illuminate\Support\Collection;

interface BackofficeTicketServiceInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array{recordsTotal: int, recordsFiltered: int, items: Collection<int, Ticket>}
     */
    public function listTicketsForDataTable(array $params): array;

    public function getTicketById(int $id): Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTicket(array $data): Ticket;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTicket(int $id, array $data): Ticket;

    public function deleteTicket(int $id): void;
}
