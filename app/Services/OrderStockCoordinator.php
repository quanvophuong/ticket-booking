<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\ApiProblemException;
use App\Models\Order;
use App\Models\Ticket;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Contracts\OrderStockCoordinatorInterface;
use App\Services\Contracts\RedisStockServiceInterface;
use App\Services\Contracts\TicketCacheServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderStockCoordinator implements OrderStockCoordinatorInterface
{
    public function __construct(
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly RedisStockServiceInterface $redisStockService,
        private readonly TicketCacheServiceInterface $ticketCacheService,
    ) {}

    public function normalizeItems(array $items): array
    {
        $normalizedQuantities = [];

        foreach ($items as $item) {
            $ticketId = (int) data_get($item, 'ticket_id', 0);
            $quantity = (int) data_get($item, 'quantity', 0);

            if ($ticketId <= 0 || $quantity <= 0) {
                continue;
            }

            $normalizedQuantities[$ticketId] = (int) data_get($normalizedQuantities, $ticketId, 0) + $quantity;
        }

        ksort($normalizedQuantities);

        if (empty($normalizedQuantities)) {
            throw new ApiProblemException(
                detail: 'Order must contain at least one valid ticket item with a positive quantity.',
                status: 422,
                title: 'Invalid Order Items',
                type: 'invalid-order-items',
                errorCode: 'INVALID_ORDER_ITEMS',
            );
        }

        return $normalizedQuantities;
    }

    public function groupOrderItems(Order $order): array
    {
        $quantitiesByTicket = [];

        foreach ($order->items as $item) {
            $ticketId = (int) $item->ticket_id;
            $quantitiesByTicket[$ticketId] = (int) data_get($quantitiesByTicket, $ticketId, 0) + (int) $item->quantity;
        }

        ksort($quantitiesByTicket);

        return $quantitiesByTicket;
    }

    public function restoreInDb(Order $order): array
    {
        $quantitiesByTicket = $this->groupOrderItems($order);

        foreach ($quantitiesByTicket as $ticketId => $quantity) {
            $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);
            if (! empty($ticket)) {
                $this->ticketRepository->restoreStock($ticket, $quantity);
            }
        }

        return $quantitiesByTicket;
    }

    public function deductInDb(Order $order): array
    {
        $quantitiesByTicket = $this->groupOrderItems($order);

        foreach ($quantitiesByTicket as $ticketId => $quantity) {
            $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

            if (empty($ticket)) {
                throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
            }

            $ticketStatus = TicketStatus::from((string) $ticket->status);
            if (! $ticketStatus->isPurchasable()) {
                throw new ApiProblemException(
                    detail: "Ticket #{$ticket->id} is not published (status: {$ticket->status}) and cannot be reserved.",
                    status: 409,
                    title: 'Ticket Not Available',
                    type: 'ticket-not-available',
                    errorCode: 'TICKET_NOT_AVAILABLE',
                    extensions: ['ticket_id' => $ticket->id, 'ticket_status' => $ticket->status],
                );
            }

            if ($ticket->available_stock < $quantity) {
                throw new ApiProblemException(
                    detail: "Insufficient stock to reactivate Order #{$order->id} for Ticket #{$ticket->id}.",
                    status: 409,
                    title: 'Insufficient Stock',
                    type: 'insufficient-stock',
                    errorCode: 'INSUFFICIENT_STOCK',
                    extensions: [
                        'ticket_id' => $ticket->id,
                        'requested_quantity' => $quantity,
                        'available_stock' => $ticket->available_stock,
                    ],
                );
            }

            $this->ticketRepository->deductStock($ticket, $quantity);
        }

        return $quantitiesByTicket;
    }

    public function syncDeltaAndInvalidateCaches(array $quantitiesByTicket, bool $isRestore, bool $forceListInvalidation = false): void
    {
        if (empty($quantitiesByTicket)) {
            return;
        }

        if ($isRestore) {
            $this->redisStockService->restoreStock($quantitiesByTicket);
        } else {
            $this->redisStockService->deductStockIfPresent($quantitiesByTicket);
        }

        $ticketIds = array_keys($quantitiesByTicket);
        $tickets = $this->ticketRepository->findByIds($ticketIds);

        $shouldInvalidateList = $forceListInvalidation;
        foreach ($tickets as $ticket) {
            $this->ticketCacheService->invalidateTicketDetail((int) $ticket->id);
            if ($ticket->status === TicketStatus::SOLD_OUT->value || $isRestore) {
                $shouldInvalidateList = true;
            }
        }

        if ($shouldInvalidateList) {
            $this->ticketCacheService->invalidateList();
        }
    }

    public function compensateRedisDeduction(array $quantitiesByTicket, array $context = []): void
    {
        if (empty($quantitiesByTicket)) {
            return;
        }

        try {
            $this->redisStockService->restoreStock($quantitiesByTicket);
        } catch (Throwable $redisException) {
            Log::critical('redis.stock.compensation_failed', array_merge($context, [
                'quantities_by_ticket' => $quantitiesByTicket,
                'error' => $redisException->getMessage(),
            ]));
        }
    }

    public function invalidateCachesAfterPurchase(array $ticketIds, bool $anySoldOut): void
    {
        foreach ($ticketIds as $ticketId) {
            $this->ticketCacheService->invalidateTicketDetail((int) $ticketId);
        }

        if ($anySoldOut) {
            $this->ticketCacheService->invalidateList();
        }
    }
}
