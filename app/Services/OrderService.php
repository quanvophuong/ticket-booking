<?php

namespace App\Services;

use App\Exceptions\ApiProblemException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\OrderServiceInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;

class OrderService implements OrderServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
    ) {}

    public function placeOrder(
        User $user,
        array $items,
        ?string $idempotencyKey = null,
        string $paymentMethod = 'bank_transfer',
    ): Order {
        // Gộp trùng ticket_id (nếu có) và sắp xếp tăng dần theo ticket_id để tránh Deadlock khi lockForUpdate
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

        try {
            return $this->executeInTransaction(
                callback: function () use (
                    $user,
                    $normalizedQuantities,
                    $idempotencyKey,
                    $paymentMethod,
                ): Order {
                    if (! blank($idempotencyKey)) {
                        $existingOrder = $this->orderRepository->findByIdempotencyKey($idempotencyKey);

                        if (! empty($existingOrder)) {
                            return $this->resolveExistingIdempotentOrder($existingOrder, $user);
                        }
                    }

                    $now = now();
                    $totalAmount = 0.0;
                    $orderItemsPayload = [];

                    foreach ($normalizedQuantities as $ticketId => $quantity) {
                        $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

                        if (empty($ticket)) {
                            throw (new ModelNotFoundException())->setModel(Ticket::class, [$ticketId]);
                        }

                        if ($ticket->status === Ticket::STATUS_SOLD_OUT || $ticket->available_stock <= 0) {
                            throw new ApiProblemException(
                                detail: "Ticket #{$ticket->id} ({$ticket->title}) is sold out.",
                                status: 409,
                                title: 'Ticket Sold Out',
                                type: 'ticket-sold-out',
                                errorCode: 'TICKET_SOLD_OUT',
                                extensions: ['ticket_id' => $ticket->id],
                            );
                        }

                        if ($ticket->status !== Ticket::STATUS_PUBLISHED) {
                            throw new ApiProblemException(
                                detail: "Ticket #{$ticket->id} is currently not available for purchase (status: {$ticket->status}).",
                                status: 409,
                                title: 'Ticket Not Available',
                                type: 'ticket-not-available',
                                errorCode: 'TICKET_NOT_AVAILABLE',
                                extensions: ['ticket_id' => $ticket->id, 'ticket_status' => $ticket->status],
                            );
                        }

                        if ($ticket->sale_start_at->greaterThan($now)) {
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

                        $this->ticketRepository->deductStock($ticket, $quantity);

                        $unitPrice = (float) $ticket->price;
                        $subtotal = round($unitPrice * $quantity, 2);
                        $totalAmount = round($totalAmount + $subtotal, 2);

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
                            'status' => Order::STATUS_PENDING,
                        ],
                        itemsData: $orderItemsPayload,
                        paymentData: [
                            'payment_method' => $paymentMethod,
                            'transaction_ref' => null,
                            'amount' => $totalAmount,
                            'status' => Payment::STATUS_PENDING,
                            'paid_at' => null,
                        ],
                    );
                },
                operation: 'orders.place',
                context: [
                    'user_id' => $user->id,
                    'ticket_ids' => array_keys($normalizedQuantities),
                    'idempotency_key' => $idempotencyKey,
                ],
            );
        } catch (UniqueConstraintViolationException $e) {
            // Nếu 2 request song song trùng Idempotency-Key: tồn kho đã được rollback ở executeInTransaction, trả về đơn đã thắng
            if (! blank($idempotencyKey)) {
                $existingOrder = $this->orderRepository->findByIdempotencyKey($idempotencyKey);

                if (! empty($existingOrder)) {
                    return $this->resolveExistingIdempotentOrder($existingOrder, $user);
                }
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
            throw (new ModelNotFoundException())->setModel(Order::class, [$orderId]);
        }

        return $order;
    }

    private function resolveExistingIdempotentOrder(Order $existingOrder, User $user): Order
    {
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
