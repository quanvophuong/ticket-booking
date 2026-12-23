<?php

namespace App\Services\Backoffice;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Services\Concerns\HandlesTransactions;
use App\Services\Contracts\BackofficePaymentServiceInterface;
use App\Services\Contracts\OrderStockCoordinatorInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BackofficePaymentService implements BackofficePaymentServiceInterface
{
    use HandlesTransactions;

    public function __construct(
        private readonly PaymentRepositoryInterface $paymentRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderStockCoordinatorInterface $stockCoordinator,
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

                $status = PaymentStatus::from((string) data_get($data, 'status', PaymentStatus::PENDING->value));
                $paidAt = data_get($data, 'paid_at');

                if ($status === PaymentStatus::COMPLETED && blank($paidAt)) {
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
                    'status' => $status->value,
                    'paid_at' => $paidAt,
                ]);

                if ($status === PaymentStatus::COMPLETED && $order->status === OrderStatus::PENDING->value) {
                    $this->orderRepository->update($order, ['status' => OrderStatus::PAID->value]);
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
        $restoredQuantities = [];

        $payment = $this->executeInTransaction(
            callback: function () use ($id, $data, &$restoredQuantities): Payment {
                $payment = $this->paymentRepository->findByIdForUpdate($id);

                if (empty($payment)) {
                    throw (new ModelNotFoundException)->setModel(Payment::class, [$id]);
                }

                $newStatus = PaymentStatus::from((string) data_get($data, 'status', $payment->status));
                $paidAt = data_get($data, 'paid_at', $payment->paid_at);

                if ($newStatus === PaymentStatus::COMPLETED && blank($paidAt)) {
                    $paidAt = now();
                }

                $updatePayload = [
                    'payment_method' => (string) data_get($data, 'payment_method', $payment->payment_method),
                    'transaction_ref' => (string) data_get($data, 'transaction_ref', $payment->transaction_ref),
                    'amount' => data_get($data, 'amount', $payment->amount),
                    'status' => $newStatus->value,
                    'paid_at' => $paidAt,
                ];

                $updatedPayment = $this->paymentRepository->update($payment, $updatePayload);
                $order = $this->orderRepository->findByIdForUpdate((int) $updatedPayment->order_id);

                if (! empty($order)) {
                    if ($newStatus === PaymentStatus::COMPLETED && $order->status === OrderStatus::PENDING->value) {
                        $this->orderRepository->update($order, ['status' => OrderStatus::PAID->value]);
                    } elseif ($newStatus === PaymentStatus::REFUNDED && $order->status === OrderStatus::PAID->value) {
                        $hasOtherCompleted = $order->payments
                            ->where('id', '!=', $updatedPayment->id)
                            ->where('status', PaymentStatus::COMPLETED->value)
                            ->isNotEmpty();

                        if (! $hasOtherCompleted) {
                            $restoredQuantities = $this->stockCoordinator->restoreInDb($order);
                            $this->orderRepository->update($order, ['status' => OrderStatus::CANCELLED->value]);
                        }
                    }
                }

                return $updatedPayment;
            },
            operation: 'backoffice.payments.update',
            context: ['payment_id' => $id],
        );

        if (! empty($restoredQuantities)) {
            $this->stockCoordinator->syncDeltaAndInvalidateCaches($restoredQuantities, isRestore: true);
        }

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
}
