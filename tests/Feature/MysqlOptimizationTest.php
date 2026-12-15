<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MysqlOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_prevent_lazy_loading_blocks_accidental_n_plus_one_queries(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::query()->create([
            'title' => 'Symphony Night',
            'price' => 400000,
            'total_stock' => 100,
            'available_stock' => 100,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $order = Order::query()->create([
                'user_id' => $user->id,
                'total_amount' => 400000,
                'status' => Order::STATUS_PAID,
            ]);

            $order->items()->create([
                'ticket_id' => $ticket->id,
                'quantity' => 1,
                'unit_price' => 400000,
                'subtotal' => 400000,
            ]);
        }

        // Khi lấy danh sách nhiều bản ghi (> 1) mà không eager load, truy cập quan hệ sẽ gây N+1 và bị chặn ngay lập tức
        $orders = Order::query()->get();

        $this->expectException(LazyLoadingViolationException::class);
        $_ = $orders[0]->items;
    }

    public function test_list_orders_api_uses_eager_loading_with_constant_query_count(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        for ($i = 1; $i <= 8; $i++) {
            $ticket = Ticket::query()->create([
                'title' => "Festival Pass #{$i}",
                'price' => 300000,
                'total_stock' => 50,
                'available_stock' => 49,
                'sale_start_at' => now()->subDay(),
                'status' => Ticket::STATUS_PUBLISHED,
            ]);

            $order = Order::query()->create([
                'user_id' => $customer->id,
                'total_amount' => 300000,
                'status' => Order::STATUS_PAID,
            ]);

            $order->items()->create([
                'ticket_id' => $ticket->id,
                'quantity' => 1,
                'unit_price' => 300000,
                'subtotal' => 300000,
            ]);

            $order->payments()->create([
                'payment_method' => 'vnpay',
                'transaction_ref' => "TXN-TEST-{$i}",
                'amount' => 300000,
                'status' => 'completed',
                'paid_at' => now(),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/orders?status=paid&per_page=10');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertJsonCount(8, 'data');

        // 4 queries cố định: orders, order_items, tickets, payments (O(1) bất kể số lượng đơn hàng)
        $this->assertLessThanOrEqual(4, count($queries));
    }

    public function test_multi_item_booking_rolls_back_entire_transaction_when_second_ticket_fails(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $ticketOne = Ticket::query()->create([
            'title' => 'Early Bird Ticket',
            'price' => 200000,
            'total_stock' => 10,
            'available_stock' => 10,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $ticketTwo = Ticket::query()->create([
            'title' => 'Almost Sold Out Ticket',
            'price' => 500000,
            'total_stock' => 10,
            'available_stock' => 1,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        // Ticket #1 đủ hàng (trừ trước do id nhỏ hơn), nhưng Ticket #2 thiếu hàng -> phải rollback cả Ticket #1
        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticketOne->id, 'quantity' => 4],
                    ['ticket_id' => $ticketTwo->id, 'quantity' => 3],
                ],
                'payment_method' => 'vnpay',
            ]);

        $response->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_STOCK');

        // Kiểm chứng rollback hoàn toàn: tồn kho Ticket #1 vẫn nguyên vẹn là 10, không có bản ghi rác
        $this->assertSame(10, $ticketOne->fresh()->available_stock);
        $this->assertSame(1, $ticketTwo->fresh()->available_stock);
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('order_items')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }
}
