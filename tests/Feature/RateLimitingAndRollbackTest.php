<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Eloquent\EloquentOrderRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class RateLimitingAndRollbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::connection()->flushdb();
    }

    public function test_auth_login_is_rate_limited_after_five_attempts_per_minute(): void
    {
        User::factory()->create([
            'email' => 'victim@example.com',
            'password' => 'correct-password',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'victim@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(401)
                ->assertHeader('X-RateLimit-Limit', '5');
        }

        // Lần thứ 6 liên tiếp bị chặn bởi throttle:auth với chuẩn RFC 7807 + Retry-After header
        $throttled = $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@example.com',
            'password' => 'wrong-password',
        ]);

        $throttled->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertJsonPath('status', 429)
            ->assertJsonPath('title', 'Too Many Requests')
            ->assertJsonPath('error_code', 'RATE_LIMIT_EXCEEDED');

        $this->assertNotEmpty($throttled->headers->get('Retry-After'));
        $this->assertGreaterThan(0, (int) $throttled->json('retry_after'));
    }

    public function test_booking_endpoint_is_rate_limited_after_ten_requests_per_minute(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = Ticket::query()->create([
            'title' => 'EDM Mega Fest',
            'price' => 300000,
            'total_stock' => 100,
            'available_stock' => 100,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/orders', [
                    'items' => [
                        ['ticket_id' => $ticket->id, 'quantity' => 1],
                    ],
                    'payment_method' => 'momo',
                ])->assertStatus(201);
        }

        $this->assertSame(90, $ticket->fresh()->available_stock);

        // Request thứ 11 bị chặn ở tầng middleware, không được phép trừ thêm tồn kho
        $throttled = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 1],
                ],
                'payment_method' => 'momo',
            ]);

        $throttled->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'RATE_LIMIT_EXCEEDED');

        $this->assertSame(90, $ticket->fresh()->available_stock);
    }

    public function test_unexpected_exception_after_stock_deduction_rolls_back_stock_and_status(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = Ticket::query()->create([
            'title' => 'Final 3 Tickets',
            'price' => 500000,
            'total_stock' => 3,
            'available_stock' => 3,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        // Giả lập lỗi phát sinh ở bước lưu Order/Payment sau khi Ticket đã bị trừ về 0 (sold_out)
        $this->app->bind(OrderRepositoryInterface::class, function () {
            return new class extends EloquentOrderRepository
            {
                public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order
                {
                    throw new RuntimeException('Simulated payment persistence crash');
                }
            };
        });

        $initialTxLevel = DB::transactionLevel();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 3],
                ],
                'payment_method' => 'bank_transfer',
            ]);

        $response->assertStatus(500)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 500);

        // Kiểm chứng rollback hoàn toàn cả available_stock (về 3) và status (về published), không rò rỉ transaction
        $freshTicket = $ticket->fresh();
        $this->assertSame($initialTxLevel, DB::transactionLevel());
        $this->assertSame(3, $freshTicket->available_stock);
        $this->assertSame(Ticket::STATUS_PUBLISHED, $freshTicket->status);
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('order_items')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_database_deadlock_rolls_back_stock_and_returns_rfc7807_concurrency_conflict(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = Ticket::query()->create([
            'title' => 'Hot Concert',
            'price' => 800000,
            'total_stock' => 10,
            'available_stock' => 10,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        // Giả lập lỗi MySQL Deadlock (SQLSTATE 40001 / Error 1213) sau khi đã trừ tồn kho
        $this->app->bind(OrderRepositoryInterface::class, function () {
            return new class extends EloquentOrderRepository
            {
                public function createOrderGraph(array $orderData, array $itemsData, array $paymentData): Order
                {
                    $pdoException = new PDOException('Deadlock found when trying to get lock; try restarting transaction');
                    $pdoException->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

                    throw new QueryException('mysql', 'INSERT INTO orders ...', [], $pdoException);
                }
            };
        });

        $initialTxLevel = DB::transactionLevel();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 2],
                ],
                'payment_method' => 'credit_card',
            ]);

        $response->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'TRANSACTION_LOCK_CONFLICT');

        $this->assertSame($initialTxLevel, DB::transactionLevel());
        $this->assertSame(10, $ticket->fresh()->available_stock);
        $this->assertSame(0, DB::table('orders')->count());
    }
}
