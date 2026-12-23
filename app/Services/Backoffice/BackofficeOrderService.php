<?php

namespace App\Services\Backoffice;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiProblemException;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficeOrderServiceInterface;
use App\Services\Contracts\OrderStockCoordinatorInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BackofficeOrderService implements BackofficeOrderServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly OrderStockCoordinatorInterface $stockCoordinator,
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

        $normalizedQuantities = $this->stockCoordinator->normalizeItems((array) data_get($data, 'items', []));
        $orderStatus = OrderStatus::from((string) data_get($data, 'status', OrderStatus::PENDING->value));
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
                $totalAmount = '0.00';
                $orderItemsPayload = [];

                foreach ($normalizedQuantities as $ticketId => $quantity) {
                    $ticket = $this->ticketRepository->findByIdForUpdate($ticketId);

                    if (empty($ticket)) {
                        throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
                    }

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
                                'requested_quantity' => $quantity,
                                'available_stock' => $ticket->available_stock,
                            ],
                        );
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

                    if ($orderStatus->holdsStock()) {
                        $this->ticketRepository->deductStock($ticket, $quantity);
                    }
                }

                $isPaid = $orderStatus === OrderStatus::PAID;

                $orderData = [
                    'user_id' => $user->id,
                    'idempotency_key' => ! blank($idempotencyKey) ? (string) $idempotencyKey : null,
                    'total_amount' => $totalAmount,
                    'status' => $orderStatus->value,
                ];

                $paymentData = [
                    'payment_method' => $paymentMethod,
                    'transaction_ref' => 'BO-'.strtoupper(Str::random(12)),
                    'amount' => $totalAmount,
                    'status' => $isPaid ? PaymentStatus::COMPLETED->value : PaymentStatus::PENDING->value,
                    'paid_at' => $isPaid ? now() : null,
                ];

                return $this->orderRepository->createOrderGraph($orderData, $orderItemsPayload, $paymentData);
            },
            operation: 'backoffice.orders.create',
            context: ['user_id' => $user->id],
        );

        $order->load('user');

        if ($orderStatus->holdsStock()) {
            $this->stockCoordinator->syncDeltaAndInvalidateCaches($normalizedQuantities, isRestore: false);
        }

        Cache::forget('backoffice:dashboard:summary');

        return $order;
    }

    public function updateOrder(int $id, array $data): Order
    {
        $targetStatus = OrderStatus::from((string) data_get($data, 'status', OrderStatus::PENDING->value));
        $deltaQuantities = [];
        $isRestore = false;

        $updatedOrder = $this->executeInTransaction(
            callback: function () use ($id, $targetStatus, &$deltaQuantities, &$isRestore): Order {
                $order = $this->orderRepository->findByIdForUpdate($id);

                if (empty($order)) {
                    throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
                }

                $currentStatus = OrderStatus::from((string) $order->status);

                if ($currentStatus->canTransitionTo($targetStatus)) {
                    if ($currentStatus->holdsStock() && $targetStatus->releasesStock()) {
                        $deltaQuantities = $this->stockCoordinator->restoreInDb($order);
                        $isRestore = true;
                    } elseif ($currentStatus->releasesStock() && $targetStatus->holdsStock()) {
                        $deltaQuantities = $this->stockCoordinator->deductInDb($order);
                        $isRestore = false;
                    }

                    $this->syncPaymentsForTransition($order, $currentStatus, $targetStatus);

                    $order = $this->orderRepository->update($order, ['status' => $targetStatus->value]);
                }

                return $order->load(['user', 'items.ticket', 'payments']);
            },
            operation: 'backoffice.orders.update',
            context: ['order_id' => $id, 'status' => $targetStatus->value],
        );

        if (! empty($deltaQuantities)) {
            $this->stockCoordinator->syncDeltaAndInvalidateCaches($deltaQuantities, isRestore: $isRestore);
        }

        Cache::forget('backoffice:dashboard:summary');

        return $updatedOrder;
    }

    public function deleteOrder(int $id): void
    {
        $restoredQuantities = [];

        $this->executeInTransaction(
            callback: function () use ($id, &$restoredQuantities): void {
                $order = $this->orderRepository->findByIdForUpdate($id);

                if (empty($order)) {
                    throw (new ModelNotFoundException)->setModel(Order::class, [$id]);
                }

                $currentStatus = OrderStatus::from((string) $order->status);
                if ($currentStatus->holdsStock()) {
                    $restoredQuantities = $this->stockCoordinator->restoreInDb($order);
                }

                $this->orderRepository->delete($order);
            },
            operation: 'backoffice.orders.delete',
            context: ['order_id' => $id],
        );

        if (! empty($restoredQuantities)) {
            $this->stockCoordinator->syncDeltaAndInvalidateCaches($restoredQuantities, isRestore: true);
        }

        Cache::forget('backoffice:dashboard:summary');
    }

    private function syncPaymentsForTransition(Order $order, OrderStatus $fromStatus, OrderStatus $toStatus): void
    {
        $targetPaymentStatus = $fromStatus->syncedPaymentStatusOnTransition($toStatus);
        if (empty($targetPaymentStatus)) {
            return;
        }

        foreach ($order->payments as $payment) {
            $currentPaymentStatus = PaymentStatus::from((string) $payment->status);

            if ($targetPaymentStatus === PaymentStatus::COMPLETED
                && in_array($currentPaymentStatus, [PaymentStatus::PENDING, PaymentStatus::REFUNDED], true)) {
                $payment->update([
                    'status' => PaymentStatus::COMPLETED->value,
                    'paid_at' => $payment->paid_at ?? now(),
                ]);
            } elseif ($targetPaymentStatus === PaymentStatus::REFUNDED
                && $currentPaymentStatus === PaymentStatus::COMPLETED) {
                $payment->update([
                    'status' => PaymentStatus::REFUNDED->value,
                ]);
            }
        }
    }
}
