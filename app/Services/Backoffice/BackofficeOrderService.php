<?php

namespace App\Services\Backoffice;

use App\Exceptions\ApiProblemException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeOrderServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BackofficeOrderService implements BackofficeOrderServiceInterface
{
    use HandlesTransactions;

    /**
     * @var array<int, string>
     */
    private const STOCK_HOLDING_STATUSES = [
        Order::STATUS_PENDING,
        Order::STATUS_PAID,
    ];

    /**
     * @var array<int, string>
     */
    private const STOCK_RELEASED_STATUSES = [
        Order::STATUS_CANCELLED,
        Order::STATUS_EXPIRED,
    ];

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function listOrdersForDataTable(array $params): array
    {
        return $this->orderRepository->paginateForDataTable($params);
    }

    public function getOrderById(int $id): Order
    {
        $order = $this->orderRepository->findByIdWithRelations($id);

        if (empty($order)) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
        }

        return $order;
    }

    public function createOrder(array $data): Order
    {
        $userId = (int) data_get($data, 'user_id', 0);
        $user = $this->userRepository->findById($userId);

        if (empty($user)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$userId]);
        }

        $items = (array) data_get($data, 'items', []);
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

        $orderStatus = (string) data_get($data, 'status', Order::STATUS_PENDING);
        $paymentMethod = (string) data_get($data, 'payment_method', 'bank_transfer');
        $idempotencyKey = data_get($data, 'idempotency_key');

        $order = $this->executeInTransaction(
            callback: function () use (
                $user,
                $normalizedQuantities,
                $orderStatus,
                $paymentMethod,
                $idempotencyKey,
            ): Order {
                $totalAmount = 0.0;
                $orderItemsPayload = [];

                foreach ($normalizedQuantities as $ticketId => $quantity) {
                    $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

                    if (empty($ticket)) {
                        throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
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
                            detail: "Ticket #{$ticket->id} is not published (status: {$ticket->status}).",
                            status: 409,
                            title: 'Ticket Not Available',
                            type: 'ticket-not-available',
                            errorCode: 'TICKET_NOT_AVAILABLE',
                            extensions: ['ticket_id' => $ticket->id, 'ticket_status' => $ticket->status],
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
                                'requested' => $quantity,
                                'available_stock' => $ticket->available_stock,
                            ],
                        );
                    }

                    $unitPrice = (float) $ticket->price;
                    $subtotal = round($unitPrice * $quantity, 2);
                    $totalAmount += $subtotal;

                    $orderItemsPayload[] = [
                        'ticket_id' => $ticket->id,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                    ];

                    if (in_array($orderStatus, self::STOCK_HOLDING_STATUSES, true)) {
                        $this->ticketRepository->deductStock($ticket, $quantity);
                    }
                }

                $isPaid = $orderStatus === Order::STATUS_PAID;

                $orderData = [
                    'user_id' => $user->id,
                    'idempotency_key' => ! blank($idempotencyKey) ? (string) $idempotencyKey : null,
                    'total_amount' => round($totalAmount, 2),
                    'status' => $orderStatus,
                ];

                $paymentData = [
                    'payment_method' => $paymentMethod,
                    'transaction_ref' => 'BO-'.strtoupper(Str::random(12)),
                    'amount' => round($totalAmount, 2),
                    'status' => $isPaid ? Payment::STATUS_COMPLETED : Payment::STATUS_PENDING,
                    'paid_at' => $isPaid ? now() : null,
                ];

                return $this->orderRepository->createOrderGraph($orderData, $orderItemsPayload, $paymentData);
            },
            operation: 'backoffice.orders.create',
            context: ['user_id' => $user->id],
        );

        Cache::forget('backoffice:dashboard:summary');

        return $order;
    }

    public function updateOrder(int $id, array $data): Order
    {
        $newStatus = (string) data_get($data, 'status', '');

        $updatedOrder = $this->executeInTransaction(
            callback: function () use ($id, $newStatus): Order {
                $order = $this->orderRepository->findByIdForUpdate($id);

                if (empty($order)) {
                    throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
                }

                $currentStatus = $order->status;

                if (! blank($newStatus) && $newStatus !== $currentStatus) {
                    $wasHolding = in_array($currentStatus, self::STOCK_HOLDING_STATUSES, true);
                    $willRelease = in_array($newStatus, self::STOCK_RELEASED_STATUSES, true);
                    $wasReleased = in_array($currentStatus, self::STOCK_RELEASED_STATUSES, true);
                    $willHold = in_array($newStatus, self::STOCK_HOLDING_STATUSES, true);

                    if ($wasHolding && $willRelease) {
                        $this->restoreOrderStock($order);
                    } elseif ($wasReleased && $willHold) {
                        $this->deductOrderStock($order);
                    }

                    $order = $this->orderRepository->update($order, ['status' => $newStatus]);
                }

                return $order->load(['user', 'items.ticket', 'payments']);
            },
            operation: 'backoffice.orders.update',
            context: ['order_id' => $id, 'status' => $newStatus],
        );

        Cache::forget('backoffice:dashboard:summary');

        return $updatedOrder;
    }

    public function deleteOrder(int $id): void
    {
        $this->executeInTransaction(
            callback: function () use ($id): void {
                $order = $this->orderRepository->findByIdForUpdate($id);

                if (empty($order)) {
                    throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
                }

                if (in_array($order->status, self::STOCK_HOLDING_STATUSES, true)) {
                    $this->restoreOrderStock($order);
                }

                $this->orderRepository->delete($order);
            },
            operation: 'backoffice.orders.delete',
            context: ['order_id' => $id],
        );

        Cache::forget('backoffice:dashboard:summary');
    }

    private function restoreOrderStock(Order $order): void
    {
        $quantitiesByTicket = [];
        foreach ($order->items as $item) {
            $ticketId = (int) $item->ticket_id;
            $quantitiesByTicket[$ticketId] = (int) data_get($quantitiesByTicket, $ticketId, 0) + (int) $item->quantity;
        }
        ksort($quantitiesByTicket);

        foreach ($quantitiesByTicket as $ticketId => $quantity) {
            $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);
            if (! empty($ticket)) {
                $this->ticketRepository->restoreStock($ticket, $quantity);
            }
        }
    }

    private function deductOrderStock(Order $order): void
    {
        $quantitiesByTicket = [];
        foreach ($order->items as $item) {
            $ticketId = (int) $item->ticket_id;
            $quantitiesByTicket[$ticketId] = (int) data_get($quantitiesByTicket, $ticketId, 0) + (int) $item->quantity;
        }
        ksort($quantitiesByTicket);

        foreach ($quantitiesByTicket as $ticketId => $quantity) {
            $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

            if (empty($ticket)) {
                throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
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
                        'requested' => $quantity,
                        'available_stock' => $ticket->available_stock,
                    ],
                );
            }

            $this->ticketRepository->deductStock($ticket, $quantity);
        }
    }
}
