<?php

namespace App\Services;

use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\RedisStockServiceInterface;
use App\Services\Contracts\TicketCacheServiceInterface;
use App\Services\Contracts\TicketServiceInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TicketService implements TicketServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly TicketCacheServiceInterface $ticketCacheService,
        private readonly RedisStockServiceInterface $redisStockService,
    ) {}

    public function listTickets(array $filters = [], int $perPage = 15): CursorPaginator
    {
        $clampedPerPage = max(1, min($perPage, 100));
        $cursor = (string) request()->query('cursor', '');
        $suffix = md5((string) json_encode([
            'status' => data_get($filters, 'status'),
            'on_sale' => (bool) data_get($filters, 'on_sale', false),
            'per_page' => $clampedPerPage,
            'cursor' => $cursor,
        ]));

        return $this->ticketCacheService->rememberList(
            $suffix,
            fn (): CursorPaginator => $this->ticketRepository->paginateWithCursor($filters, $clampedPerPage),
        );
    }

    public function getTicketById(int $id): Ticket
    {
        return $this->ticketCacheService->rememberTicket($id, function () use ($id): Ticket {
            $ticket = $this->ticketRepository->findById($id);

            if (empty($ticket)) {
                throw (new ModelNotFoundException)->setModel(Ticket::class, [$id]);
            }

            return $ticket;
        });
    }

    public function createTicket(array $data): Ticket
    {
        $ticket = $this->executeInTransaction(
            callback: function () use ($data): Ticket {
                if (blank(data_get($data, 'available_stock'))) {
                    $data['available_stock'] = data_get($data, 'total_stock');
                }

                return $this->ticketRepository->create($data);
            },
            operation: 'tickets.create',
            context: ['title' => data_get($data, 'title')],
        );

        $this->ticketCacheService->invalidateList();
        $this->redisStockService->syncTicketStock($ticket->id, (int) $ticket->available_stock);

        return $ticket;
    }
}
