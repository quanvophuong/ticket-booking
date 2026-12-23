<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeTicketServiceInterface;
use App\Services\Contracts\RedisStockServiceInterface;
use App\Services\Contracts\TicketCacheServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

class BackofficeTicketService implements BackofficeTicketServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly TicketCacheServiceInterface $ticketCacheService,
        private readonly RedisStockServiceInterface $redisStockService,
    ) {}

    public function listTicketsForDataTable(array $params): array
    {
        return $this->ticketRepository->paginateForDataTable($params);
    }

    public function getTicketById(int $id): Ticket
    {
        $ticket = $this->ticketRepository->findById($id);

        if (empty($ticket)) {
            throw (new ModelNotFoundException)->setModel(Ticket::class, [$id]);
        }

        return $ticket;
    }

    public function createTicket(array $data): Ticket
    {
        $ticket = $this->executeInTransaction(
            callback: function () use ($data): Ticket {
                if (blank(data_get($data, 'available_stock'))) {
                    $data['available_stock'] = (int) data_get($data, 'total_stock', 0);
                }

                if (blank(data_get($data, 'status'))) {
                    $data['status'] = Ticket::STATUS_DRAFT;
                }

                return $this->ticketRepository->create($data);
            },
            operation: 'backoffice.tickets.create',
            context: ['title' => data_get($data, 'title')],
        );

        $this->ticketCacheService->invalidateList();
        $this->redisStockService->syncTicketStock($ticket->id, (int) $ticket->available_stock);

        return $ticket;
    }

    public function updateTicket(int $id, array $data): Ticket
    {
        $ticket = $this->getTicketById($id);

        $updated = $this->executeInTransaction(
            callback: function () use ($ticket, $data): Ticket {
                return $this->ticketRepository->update($ticket, $data);
            },
            operation: 'backoffice.tickets.update',
            context: ['ticket_id' => $ticket->id],
        );

        $this->ticketCacheService->invalidateTicket($updated->id);
        $this->redisStockService->syncTicketStock($updated->id, (int) $updated->available_stock);

        return $updated;
    }

    public function deleteTicket(int $id): void
    {
        $ticket = $this->getTicketById($id);

        if ($ticket->orderItems()->exists()) {
            throw new ApiProblemException(
                detail: "Ticket #{$ticket->id} cannot be deleted because it is referenced by existing orders.",
                status: 409,
                title: 'Ticket In Use',
                type: 'ticket-in-use',
                errorCode: 'TICKET_IN_USE',
                extensions: ['ticket_id' => $ticket->id],
            );
        }

        try {
            $this->executeInTransaction(
                callback: function () use ($ticket): void {
                    $this->ticketRepository->delete($ticket);
                },
                operation: 'backoffice.tickets.delete',
                context: ['ticket_id' => $ticket->id],
            );

            $this->ticketCacheService->invalidateTicket($ticket->id);
            $this->redisStockService->invalidateTicketStock($ticket->id);
        } catch (QueryException $e) {
            $sqlState = (string) data_get($e->errorInfo, 0, '');
            $driverCode = (int) data_get($e->errorInfo, 1, 0);

            if ($sqlState === '23000' || in_array($driverCode, [1451, 19], true)) {
                throw new ApiProblemException(
                    detail: "Ticket #{$ticket->id} cannot be deleted because it is referenced by existing orders.",
                    status: 409,
                    title: 'Ticket In Use',
                    type: 'ticket-in-use',
                    errorCode: 'TICKET_IN_USE',
                    extensions: ['ticket_id' => $ticket->id],
                );
            }

            throw $e;
        }
    }
}
