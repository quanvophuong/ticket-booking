<?php

namespace App\Services\Backoffice;

use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficePaymentServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BackofficePaymentService implements BackofficePaymentServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly TicketRepositoryInterface $ticketRepository,
    ) {}

    public function listPaymentsForDataTable(array $params): array
    {
        return $this->paymentRepository->paginateForDataTable($params);
    }

    public function getPaymentById(int $id): Payment
    {
        $payment = $this->paymentRepository->findById($id);

        if (empty($payment)) {
            throw (new ModelNotFoundException)->setModel(Payment::class, [$id]);
        }

        return $payment;
    }

    public function createPayment(array $data): Payment
    {
        $orderId = (int) data_get($data, 'order_id', 0);

        $payment = $this->executeInTransaction(
            callback: function () use ($orderId, $data): Payment {
                $order = $this->orderRepository->findByIdForUpdate($orderId);

                if (empty($order)) {
                    throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
                }

                $status = (string) data_get($data, 'status', Payment::STATUS_PENDING);
                $paidAt = data_get($data, 'paid_at');

                if ($status === Payment::STATUS_COMPLETED && blank($paidAt)) {
                    $paidAt = now();
                }

                $txRef = (string) data_get($data, 'transaction_ref', '');
                if (blank($txRef)) {
                    $txRef = 'BO-'.strtoupper(Str::random(12));
                }

                $payment = $this->paymentRepository->create([
                    'order_id' => $order->id,
                    'payment_method' => (string) data_get($data, 'payment_method', 'bank_transfer'),
                    'transaction_ref' => $txRef,
                    'amount' => (float) data_get($data, 'amount', $order->total_amount),
                    'status' => $status,
                    'paid_at' => $paidAt,
                ]);

                if ($status === Payment::STATUS_COMPLETED && $order->status === Order::STATUS_PENDING) {
                    $this->orderRepository->update($order, ['status' => Order::STATUS_PAID]);
                }

                return $payment;
            },
            operation: 'backoffice.payments.create',
            context: ['order_id' => $orderId],
        );

        Cache::forget('backoffice:dashboard:summary');

        return $payment;
    }

    public function updatePayment(int $id, array $data): Payment
    {
        $payment = $this->executeInTransaction(
            callback: function () use ($id, $data): Payment {
                $payment = $this->paymentRepository->findByIdForUpdate($id);

                if (empty($payment)) {
                    throw (new ModelNotFoundException)->setModel(Payment::class, [$id]);
                }

                $newStatus = (string) data_get($data, 'status', $payment->status);
                $paidAt = data_get($data, 'paid_at', $payment->paid_at);

                if ($newStatus === Payment::STATUS_COMPLETED && blank($paidAt)) {
                    $paidAt = now();
                }

                $updatePayload = [
                    'payment_method' => (string) data_get($data, 'payment_method', $payment->payment_method),
                    'transaction_ref' => (string) data_get($data, 'transaction_ref', $payment->transaction_ref),
                    'amount' => data_get($data, 'amount', $payment->amount),
                    'status' => $newStatus,
                    'paid_at' => $paidAt,
                ];

                $updatedPayment = $this->paymentRepository->update($payment, $updatePayload);
                $order = $this->orderRepository->findByIdForUpdate((int) $updatedPayment->order_id);

                if (! empty($order)) {
                    if ($newStatus === Payment::STATUS_COMPLETED && $order->status === Order::STATUS_PENDING) {
                        $this->orderRepository->update($order, ['status' => Order::STATUS_PAID]);
                    } elseif ($newStatus === Payment::STATUS_REFUNDED && $order->status === Order::STATUS_PAID) {
                        $hasOtherCompleted = $order->payments
                            ->where('id', '!=', $updatedPayment->id)
                            ->where('status', Payment::STATUS_COMPLETED)
                            ->isNotEmpty();

                        if (! $hasOtherCompleted) {
                            $this->restoreOrderStock($order);
                            $this->orderRepository->update($order, ['status' => Order::STATUS_CANCELLED]);
                        }
                    }
                }

                return $updatedPayment;
            },
            operation: 'backoffice.payments.update',
            context: ['payment_id' => $id],
        );

        Cache::forget('backoffice:dashboard:summary');

        return $payment;
    }

    public function deletePayment(int $id): void
    {
        $this->executeInTransaction(
            callback: function () use ($id): void {
                $payment = $this->paymentRepository->findByIdForUpdate($id);

                if (empty($payment)) {
                    throw (new ModelNotFoundException)->setModel(Payment::class, [$id]);
                }

                $this->paymentRepository->delete($payment);
            },
            operation: 'backoffice.payments.delete',
            context: ['payment_id' => $id],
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
}
