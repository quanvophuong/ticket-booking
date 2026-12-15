<?php

namespace App\Services;

use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\TicketServiceInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TicketService implements TicketServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly TicketRepositoryInterface $ticketRepository,
    ) {}

    public function listTickets(array $filters = [], int $perPage = 15): CursorPaginator
    {
        $clampedPerPage = max(1, min($perPage, 100));

        return $this->ticketRepository->paginateWithCursor($filters, $clampedPerPage);
    }

    public function getTicketById(int $id): Ticket
    {
        $ticket = $this->ticketRepository->findById($id);

        if (empty($ticket)) {
            throw (new ModelNotFoundException())->setModel(Ticket::class, [$id]);
        }

        return $ticket;
    }

    public function createTicket(array $data): Ticket
    {
        return $this->executeInTransaction(
            callback: function () use ($data): Ticket {
                if (blank(data_get($data, 'available_stock'))) {
                    $data['available_stock'] = data_get($data, 'total_stock');
                }

                return $this->ticketRepository->create($data);
            },
            operation: 'tickets.create',
            context: ['title' => data_get($data, 'title')],
        );
    }
}
