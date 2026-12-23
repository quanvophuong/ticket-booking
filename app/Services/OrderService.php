<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiProblemException;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\OrderServiceInterface;
use App\Services\Contracts\OrderStockCoordinatorInterface;
use App\Services\Contracts\RedisStockServiceInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Throwable;

class OrderService implements OrderServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly RedisStockServiceInterface $redisStockService,
        private readonly OrderStockCoordinatorInterface $stockCoordinator,
    ) {}

    public function placeOrder(
        User $user,
        array $items,
        ?string $idempotencyKey = null,
        string $paymentMethod = 'bank_transfer',
    ): Order {
        $normalizedQuantities = $this->stockCoordinator->normalizeItems($items);

        if (! blank($idempotencyKey)) {
            $existingOrder = $this->findExistingIdempotentOrder($idempotencyKey, $user);
            if (! empty($existingOrder)) {
                return $existingOrder;
            }
        }

        // Trừ tồn kho nguyên tử trên Redis bằng Lua Script trước khi mở DB transaction
        $this->redisStockService->deductStock($normalizedQuantities);
        $redisDeducted = true;
        $anySoldOut = false;

        try {
            $order = $this->executeInTransaction(
                callback: function () use (
                    $user,
                    $normalizedQuantities,
                    $idempotencyKey,
                    $paymentMethod,
                    &$redisDeducted,
                    &$anySoldOut,
                ): Order {
                    if (! blank($idempotencyKey)) {
                        $existingOrder = $this->findExistingIdempotentOrder($idempotencyKey, $user);
                        if (! empty($existingOrder)) {
                            $this->stockCoordinator->compensateRedisDeduction($normalizedQuantities, [
                                'user_id' => $user->id,
                                'reason' => 'duplicate_idempotency_key',
                            ]);
                            $redisDeducted = false;

                            return $existingOrder;
                        }
                    }

                    return $this->persistOrderInTransaction(
                        user: $user,
                        normalizedQuantities: $normalizedQuantities,
                        idempotencyKey: $idempotencyKey,
                        paymentMethod: $paymentMethod,
                        anySoldOut: $anySoldOut,
                    );
                },
                operation: 'orders.place',
                context: [
                    'user_id' => $user->id,
                    'ticket_ids' => array_keys($normalizedQuantities),
                    'idempotency_key' => $idempotencyKey,
                ],
            );

            $this->stockCoordinator->invalidateCachesAfterPurchase(
                array_keys($normalizedQuantities),
                $anySoldOut,
            );

            return $order;
        } catch (UniqueConstraintViolationException $e) {
            if ($redisDeducted) {
                $this->stockCoordinator->compensateRedisDeduction($normalizedQuantities, [
                    'user_id' => $user->id,
                    'reason' => 'unique_constraint_race',
                ]);
                $redisDeducted = false;
            }

            if (! blank($idempotencyKey)) {
                $existingOrder = $this->findExistingIdempotentOrder($idempotencyKey, $user);
                if (! empty($existingOrder)) {
                    return $existingOrder;
                }
            }

            throw $e;
        } catch (Throwable $e) {
            if ($redisDeducted) {
                $this->stockCoordinator->compensateRedisDeduction($normalizedQuantities, [
                    'user_id' => $user->id,
                    'reason' => 'transaction_failure',
                ]);
                $redisDeducted = false;
            }

            throw $e;
        }
    }

    public function listUserOrders(User $user, array $filters = [], int $perPage = 15): CursorPaginator
    {
        $clampedPerPage = max(1, min($perPage, 100));

        return $this->orderRepository->paginateForUserWithCursor($user->id, $filters, $clampedPerPage);
    }

    public function getUserOrder(User $user, int $orderId): Order
    {
        $order = $this->orderRepository->findByIdForUser($orderId, $user->id);

        if (empty($order)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        return $order;
    }

    /**
     * @param  array<int, int>  $normalizedQuantities
     */
    private function persistOrderInTransaction(
        User $user,
        array $normalizedQuantities,
        ?string $idempotencyKey,
        string $paymentMethod,
        bool &$anySoldOut,
    ): Order {
        $now = now();
        $totalAmount = '0.00';
        $orderItemsPayload = [];

        foreach ($normalizedQuantities as $ticketId => $quantity) {
            $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

            if (empty($ticket)) {
                throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
            }

            $this->validateTicketForOrder($ticket, $quantity, $now);

            $updatedTicket = $this->ticketRepository->deductStock($ticket, $quantity);
            if ($updatedTicket->status === TicketStatus::SOLD_OUT->value) {
                $anySoldOut = true;
            }

            $unitPrice = number_format((float) $ticket->price, 2, '.', '');
            $subtotal = bcmul($unitPrice, (string) $quantity, 2);
            $totalAmount = bcadd($totalAmount, $subtotal, 2);

            $orderItemsPayload[] = [
                'ticket_id' => $ticket->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
            ];
        }

        return $this->orderRepository->createOrderGraph(
            orderData: [
                'user_id' => $user->id,
                'idempotency_key' => ! blank($idempotencyKey) ? $idempotencyKey : null,
                'total_amount' => $totalAmount,
                'status' => OrderStatus::PENDING->value,
            ],
            itemsData: $orderItemsPayload,
            paymentData: [
                'payment_method' => $paymentMethod,
                'transaction_ref' => null,
                'amount' => $totalAmount,
                'status' => PaymentStatus::PENDING->value,
                'paid_at' => null,
            ],
        );
    }

    private function validateTicketForOrder(Ticket $ticket, int $quantity, Carbon $now): void
    {
        $ticketStatus = TicketStatus::from((string) $ticket->status);

        if ($ticketStatus === TicketStatus::SOLD_OUT || $ticket->available_stock <= 0) {
            throw new ApiProblemException(
                detail: "Ticket #{$ticket->id} ({$ticket->title}) is sold out.",
                status: 409,
                title: 'Ticket Sold Out',
                type: 'ticket-sold-out',
                errorCode: 'TICKET_SOLD_OUT',
                extensions: ['ticket_id' => $ticket->id],
            );
        }

        if (! $ticketStatus->isPurchasable()) {
            throw new ApiProblemException(
                detail: "Ticket #{$ticket->id} is currently not available for purchase (status: {$ticket->status}).",
                status: 409,
                title: 'Ticket Not Available',
                type: 'ticket-not-available',
                errorCode: 'TICKET_NOT_AVAILABLE',
                extensions: ['ticket_id' => $ticket->id, 'ticket_status' => $ticket->status],
            );
        }

        if (! empty($ticket->sale_start_at) && $ticket->sale_start_at->greaterThan($now)) {
            throw new ApiProblemException(
                detail: "Ticket #{$ticket->id} sale has not started yet.",
                status: 409,
                title: 'Sale Not Started',
                type: 'ticket-sale-not-started',
                errorCode: 'TICKET_SALE_NOT_STARTED',
                extensions: [
                    'ticket_id' => $ticket->id,
                    'sale_start_at' => $ticket->sale_start_at->toIso8601String(),
                ],
            );
        }

        if (! empty($ticket->sale_end_at) && $ticket->sale_end_at->lessThan($now)) {
            throw new ApiProblemException(
                detail: "Ticket #{$ticket->id} sale has already ended.",
                status: 409,
                title: 'Sale Ended',
                type: 'ticket-sale-ended',
                errorCode: 'TICKET_SALE_ENDED',
                extensions: [
                    'ticket_id' => $ticket->id,
                    'sale_end_at' => $ticket->sale_end_at->toIso8601String(),
                ],
            );
        }

        if ($ticket->available_stock < $quantity) {
            throw new ApiProblemException(
                detail: "Insufficient stock for Ticket #{$ticket->id}. Requested {$quantity}, available {$ticket->available_stock}.",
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
    }

    private function findExistingIdempotentOrder(string $idempotencyKey, User $user): ?Order
    {
        $existingOrder = $this->orderRepository->findByIdempotencyKey($idempotencyKey);

        if (empty($existingOrder)) {
            return null;
        }

        if ($existingOrder->user_id !== $user->id) {
            throw new ApiProblemException(
                detail: 'This idempotency key has already been used by another account.',
                status: 409,
                title: 'Idempotency Key Conflict',
                type: 'idempotency-conflict',
                errorCode: 'IDEMPOTENCY_KEY_CONFLICT',
            );
        }

        return $existingOrder;
    }
}
