<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSeeder extends Seeder
{
    public const TOTAL_ORDERS = 50_000;

    public const CHUNK_SIZE = 2_000;

    private const PAYMENT_METHODS = [
        'credit_card',
        'bank_transfer',
        'momo',
        'vnpay',
    ];

    public function run(): void
    {
        DB::disableQueryLog();

        $existingCount = DB::table('orders')->count();
        $remaining = self::TOTAL_ORDERS - $existingCount;

        if ($remaining <= 0) {
            $this->command?->info("Orders table already has {$existingCount} records. Skipping.");

            return;
        }

        $userIds = DB::table('users')->pluck('id')->all();
        $tickets = DB::table('tickets')
            ->select('id', 'price')
            ->limit(15_000)
            ->get()
            ->all();

        if (empty($userIds) || empty($tickets)) {
            $this->command?->warn('Cannot seed orders without users and tickets.');

            return;
        }

        $userCount = count($userIds);
        $ticketCount = count($tickets);
        $methodCount = count(self::PAYMENT_METHODS);
        $baseTimestamp = now()->getTimestamp();

        $startOrderId = (int) DB::table('orders')->max('id') + 1;
        $endOrderId = $startOrderId + $remaining - 1;

        $orderChunk = [];
        $itemChunk = [];
        $paymentChunk = [];
        $insertedPayments = 0;

        for ($orderId = $startOrderId; $orderId <= $endOrderId; $orderId++) {
            $userId = $userIds[($orderId * 31) % $userCount];
            $ticket = $tickets[($orderId * 17) % $ticketCount];
            $quantity = ($orderId % 4) + 1; // 1 -> 4 vé mỗi đơn
            $unitPrice = (float) $ticket->price;
            $totalAmount = round($unitPrice * $quantity, 2);

            // Trải thời gian tạo đơn trong 90 ngày gần nhất để test composite index (user_id, status, created_at)
            $createdTs = $baseTimestamp - (($orderId * 5381) % (90 * 86400));
            $createdAt = date('Y-m-d H:i:s', $createdTs);

            $mod = $orderId % 20;
            if ($mod < 12) {
                $orderStatus = Order::STATUS_PAID;       // 60%
            } elseif ($mod < 15) {
                $orderStatus = Order::STATUS_PENDING;    // 15%
            } elseif ($mod < 18) {
                $orderStatus = Order::STATUS_CANCELLED;  // 15%
            } else {
                $orderStatus = Order::STATUS_EXPIRED;    // 10%
            }

            // 85% có idempotency_key duy nhất, 15% để null (kiểm thử unique nullable)
            $idempotencyKey = ($orderId % 7 === 0)
                ? null
                : sprintf('idem-%08d-%s', $orderId, substr(md5((string) $orderId), 0, 12));

            $orderChunk[] = [
                'id' => $orderId,
                'user_id' => $userId,
                'idempotency_key' => $idempotencyKey,
                'total_amount' => $totalAmount,
                'status' => $orderStatus,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            $itemChunk[] = [
                'order_id' => $orderId,
                'ticket_id' => $ticket->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $totalAmount,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            // Tạo bản ghi thanh toán tương ứng cho các đơn paid, pending và một nửa đơn cancelled
            if ($orderStatus === Order::STATUS_PAID) {
                $paidAt = date('Y-m-d H:i:s', $createdTs + 45);
                $paymentChunk[] = [
                    'order_id' => $orderId,
                    'payment_method' => self::PAYMENT_METHODS[$orderId % $methodCount],
                    'transaction_ref' => sprintf('TXN-%08d-%s', $orderId, strtoupper(substr(md5('txn-'.$orderId), 0, 10))),
                    'amount' => $totalAmount,
                    'status' => Payment::STATUS_COMPLETED,
                    'paid_at' => $paidAt,
                    'created_at' => $createdAt,
                    'updated_at' => $paidAt,
                ];
            } elseif ($orderStatus === Order::STATUS_PENDING) {
                $paymentChunk[] = [
                    'order_id' => $orderId,
                    'payment_method' => self::PAYMENT_METHODS[$orderId % $methodCount],
                    'transaction_ref' => null,
                    'amount' => $totalAmount,
                    'status' => Payment::STATUS_PENDING,
                    'paid_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            } elseif ($orderStatus === Order::STATUS_CANCELLED && ($orderId % 2 === 0)) {
                $paymentChunk[] = [
                    'order_id' => $orderId,
                    'payment_method' => self::PAYMENT_METHODS[$orderId % $methodCount],
                    'transaction_ref' => sprintf('TXN-FAIL-%08d', $orderId),
                    'amount' => $totalAmount,
                    'status' => Payment::STATUS_FAILED,
                    'paid_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }

            if (count($orderChunk) >= self::CHUNK_SIZE) {
                $insertedPayments += count($paymentChunk);
                $this->flushChunks($orderChunk, $itemChunk, $paymentChunk);
                $orderChunk = [];
                $itemChunk = [];
                $paymentChunk = [];
            }
        }

        if (! empty($orderChunk)) {
            $insertedPayments += count($paymentChunk);
            $this->flushChunks($orderChunk, $itemChunk, $paymentChunk);
        }

        $this->command?->info(
            "Seeded {$remaining} orders, {$remaining} order_items, and {$insertedPayments} payments."
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $orderChunk
     * @param  array<int, array<string, mixed>>  $itemChunk
     * @param  array<int, array<string, mixed>>  $paymentChunk
     */
    private function flushChunks(array $orderChunk, array $itemChunk, array $paymentChunk): void
    {
        DB::transaction(function () use ($orderChunk, $itemChunk, $paymentChunk): void {
            DB::table('orders')->insert($orderChunk);
            DB::table('order_items')->insert($itemChunk);

            if (! empty($paymentChunk)) {
                DB::table('payments')->insert($paymentChunk);
            }
        });
    }
}
