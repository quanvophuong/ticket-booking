<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ApiProblemException;
use App\Exceptions\ProblemDetailsRenderer;
use App\Models\Admin;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contracts\OrderServiceInterface;
use App\Services\Contracts\RedisStockServiceInterface;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Week2ConcurrencyAndRedisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Redis::connection()->flushdb();
    }

    private function createPublishedTicket(int $stock = 10, float $price = 150000): Ticket
    {
        return Ticket::query()->create([
            'title' => 'Week 2 Concert '.uniqid(),
            'description' => 'High concurrency event',
            'venue' => 'National Stadium',
            'event_date' => now()->addDays(15),
            'price' => $price,
            'total_stock' => $stock,
            'available_stock' => $stock,
            'sale_start_at' => now()->subHour(),
            'sale_end_at' => now()->addDays(10),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);
    }

    public function test_ticket_cache_aside_serves_from_cache_and_invalidates_on_mutation(): void
    {
        $ticket = $this->createPublishedTicket(stock: 25);

        // First request: cache miss -> loads from DB and caches
        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 25);

        // Second request: cache hit -> zero DB queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 25);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Expected cached ticket detail to be served with 0 DB queries.');

        // Backoffice update invalidates cache and syncs Redis stock
        $this->seed([BackofficePermissionSeeder::class, AdminSeeder::class]);
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/tickets/{$ticket->id}", [
                'title' => $ticket->title,
                'price' => $ticket->price,
                'sale_start_at' => $ticket->sale_start_at->toDateTimeString(),
                'status' => Ticket::STATUS_PUBLISHED,
                'available_stock' => 40,
                'total_stock' => 40,
            ])
            ->assertOk();

        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 40);
    }

    public function test_redis_lua_script_atomically_deducts_and_protects_multi_ticket_stock(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($user);

        $ticketA = $this->createPublishedTicket(stock: 5);
        $ticketB = $this->createPublishedTicket(stock: 1);

        // Order 2 of A and 2 of B -> B lacks stock -> Lua rejects atomically, A is NOT deducted
        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [
                ['ticket_id' => $ticketA->id, 'quantity' => 2],
                ['ticket_id' => $ticketB->id, 'quantity' => 2],
            ],
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'INSUFFICIENT_STOCK');

        $this->assertSame(5, $ticketA->refresh()->available_stock);
        $this->assertSame(1, $ticketB->refresh()->available_stock);
        $this->assertSame('5', (string) Redis::connection()->get("tb:tickets:stock:{$ticketA->id}"));
        $this->assertSame('1', (string) Redis::connection()->get("tb:tickets:stock:{$ticketB->id}"));

        // Valid order of 2 of A and 1 of B -> both deducted atomically in Redis and MySQL
        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [
                ['ticket_id' => $ticketA->id, 'quantity' => 2],
                ['ticket_id' => $ticketB->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $this->assertSame(3, $ticketA->refresh()->available_stock);
        $this->assertSame(0, $ticketB->refresh()->available_stock);
        $this->assertSame('3', (string) Redis::connection()->get("tb:tickets:stock:{$ticketA->id}"));
        $this->assertSame('0', (string) Redis::connection()->get("tb:tickets:stock:{$ticketB->id}"));
    }

    public function test_redis_stock_compensation_restores_stock_if_db_fails(): void
    {
        $stockService = app(RedisStockServiceInterface::class);
        $ticket = $this->createPublishedTicket(stock: 10);

        $stockService->deductStock([$ticket->id => 4]);
        $this->assertSame('6', (string) Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));

        $stockService->restoreStock([$ticket->id => 4]);
        $this->assertSame('10', (string) Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));
    }

    public function test_idempotency_middleware_replays_response_and_blocks_in_flight_requests(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($user);

        $ticket = $this->createPublishedTicket(stock: 10);
        $key = 'idem-week2-'.uniqid();
        $payload = [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $ticket->id, 'quantity' => 3]],
        ];

        $first = $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', $payload)
            ->assertCreated()
            ->assertHeader('X-Idempotent-Replayed', 'false');

        $orderId = $first->json('data.id');

        // Replay with same key -> returns exact same order without deducting stock again
        $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', $payload)
            ->assertCreated()
            ->assertHeader('X-Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $orderId);

        $this->assertSame(7, $ticket->refresh()->available_stock);
        $this->assertDatabaseCount('orders', 1);

        // Simulate in-flight lock for a new key -> 409 IDEMPOTENCY_IN_FLIGHT
        $inFlightKey = 'idem-inflight-'.uniqid();
        $cacheKey = 'idempotency:'.md5('POST|api/v1/orders|'.$user->id.'|'.$inFlightKey);
        $lock = Cache::lock("lock:{$cacheKey}", 15);
        $this->assertTrue($lock->get());

        try {
            $this->withHeaders(['Idempotency-Key' => $inFlightKey])
                ->postJson('/api/v1/orders', $payload)
                ->assertStatus(409)
                ->assertJsonPath('error_code', 'IDEMPOTENCY_IN_FLIGHT');
        } finally {
            $lock->release();
        }
    }

    public function test_end_to_end_redis_compensation_when_db_check_fails(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($user);

        // Draft ticket has stock 10 in DB & Redis, but fails DB status check
        $draftTicket = Ticket::query()->create([
            'title' => 'Draft Event',
            'venue' => 'Arena',
            'event_date' => now()->addDays(10),
            'price' => 100000,
            'total_stock' => 10,
            'available_stock' => 10,
            'sale_start_at' => now()->subHour(),
            'sale_end_at' => now()->addDays(5),
            'status' => Ticket::STATUS_DRAFT,
        ]);

        // Future sale_start_at ticket
        $futureTicket = Ticket::query()->create([
            'title' => 'Future Sale Event',
            'venue' => 'Arena',
            'event_date' => now()->addDays(20),
            'price' => 100000,
            'total_stock' => 8,
            'available_stock' => 8,
            'sale_start_at' => now()->addDays(2),
            'sale_end_at' => now()->addDays(5),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $draftTicket->id, 'quantity' => 3]],
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'TICKET_NOT_AVAILABLE');

        $this->assertSame('10', (string) Redis::connection()->get("tb:tickets:stock:{$draftTicket->id}"));

        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $futureTicket->id, 'quantity' => 2]],
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'TICKET_SALE_NOT_STARTED');

        $this->assertSame('8', (string) Redis::connection()->get("tb:tickets:stock:{$futureTicket->id}"));
    }

    public function test_idempotency_validates_key_length_payload_mismatch_and_cross_user_conflict(): void
    {
        $userA = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $userB = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = $this->createPublishedTicket(stock: 10);

        // Header > 100 chars -> 422 before touching Redis stock
        Sanctum::actingAs($userA);
        $this->withHeaders(['Idempotency-Key' => str_repeat('a', 101)])
            ->postJson('/api/v1/orders', [
                'payment_method' => 'vnpay',
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.idempotency_key.0', 'The idempotency key field must not be greater than 100 characters.');

        $this->assertNull(Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));

        // Valid order by User A
        $key = 'idem-payload-'.uniqid();
        $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', [
                'payment_method' => 'vnpay',
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 2]],
            ])
            ->assertCreated();

        // Replay with same key but different quantity -> 409 IDEMPOTENCY_PAYLOAD_MISMATCH
        $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', [
                'payment_method' => 'vnpay',
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 5]],
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'IDEMPOTENCY_PAYLOAD_MISMATCH');

        // Different user reusing the same key in DB -> 409 IDEMPOTENCY_KEY_CONFLICT & Redis stock restored
        Sanctum::actingAs($userB);
        $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/orders', [
                'payment_method' => 'vnpay',
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 1]],
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'IDEMPOTENCY_KEY_CONFLICT');

        $this->assertSame('8', (string) Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));
    }

    public function test_customer_cannot_view_another_customers_order_idor_protection(): void
    {
        $userA = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $userB = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = $this->createPublishedTicket(stock: 5);

        Sanctum::actingAs($userA);
        $orderRes = $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $ticket->id, 'quantity' => 1]],
        ])->assertCreated();

        $orderId = (int) $orderRes->json('data.id');

        Sanctum::actingAs($userB);
        $this->getJson("/api/v1/orders/{$orderId}")
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_lock_timeout_exception_renders_rfc7807_503_with_retry_after(): void
    {
        $response = ProblemDetailsRenderer::render(new LockTimeoutException('Lock timed out'), request());

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame('2', $response->headers->get('Retry-After'));

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame('LOCK_TIMEOUT', data_get($payload, 'error_code'));
    }

    public function test_flash_sale_order_only_invalidates_list_cache_when_ticket_sells_out(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($user);

        $ticket = $this->createPublishedTicket(stock: 5);

        // Warm both list cache and detail cache
        $this->getJson('/api/v1/tickets')->assertOk();
        $this->getJson("/api/v1/tickets/{$ticket->id}")->assertOk();

        $this->assertFalse(Cache::has('tickets:list:version'));
        $this->assertTrue(Cache::has("tickets:detail:{$ticket->id}"));

        // Partial purchase (5 -> 3): detail cache cleared, list version NOT churned
        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $ticket->id, 'quantity' => 2]],
        ])->assertCreated();

        $this->assertFalse(Cache::has("tickets:detail:{$ticket->id}"));
        $this->assertFalse(Cache::has('tickets:list:version'));

        // Final purchase selling out ticket (3 -> 0): list version IS invalidated
        $this->postJson('/api/v1/orders', [
            'payment_method' => 'vnpay',
            'items' => [['ticket_id' => $ticket->id, 'quantity' => 3]],
        ])->assertCreated();

        $this->assertSame(2, (int) Cache::get('tickets:list:version'));
    }

    public function test_redis_compensation_failure_does_not_swallow_original_exception(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $draftTicket = Ticket::query()->create([
            'title' => 'Draft Ticket',
            'venue' => 'Arena',
            'event_date' => now()->addDays(10),
            'price' => 100000,
            'total_stock' => 10,
            'available_stock' => 10,
            'sale_start_at' => now()->subHour(),
            'sale_end_at' => now()->addDays(5),
            'status' => TicketStatus::DRAFT->value,
        ]);

        $mockRedisStock = $this->createMock(RedisStockServiceInterface::class);
        $mockRedisStock->expects($this->once())->method('deductStock');
        $mockRedisStock->expects($this->once())
            ->method('restoreStock')
            ->willThrowException(new \RuntimeException('Redis connection lost'));

        $this->app->instance(RedisStockServiceInterface::class, $mockRedisStock);

        $orderService = app(OrderServiceInterface::class);

        try {
            $orderService->placeOrder($user, [
                ['ticket_id' => $draftTicket->id, 'quantity' => 1],
            ]);
            $this->fail('Expected ApiProblemException to be thrown.');
        } catch (ApiProblemException $e) {
            $this->assertSame('TICKET_NOT_AVAILABLE', $e->getErrorCode());
        }
    }

    public function test_domain_enums_enforce_stock_and_payment_transition_rules(): void
    {
        $this->assertTrue(OrderStatus::PENDING->holdsStock());
        $this->assertTrue(OrderStatus::PAID->holdsStock());
        $this->assertTrue(OrderStatus::CANCELLED->releasesStock());
        $this->assertTrue(OrderStatus::EXPIRED->releasesStock());

        $this->assertSame(PaymentStatus::COMPLETED, OrderStatus::PENDING->syncedPaymentStatusOnTransition(OrderStatus::PAID));
        $this->assertSame(PaymentStatus::COMPLETED, OrderStatus::CANCELLED->syncedPaymentStatusOnTransition(OrderStatus::PAID));
        $this->assertSame(PaymentStatus::REFUNDED, OrderStatus::PAID->syncedPaymentStatusOnTransition(OrderStatus::CANCELLED));
        $this->assertNull(OrderStatus::PENDING->syncedPaymentStatusOnTransition(OrderStatus::CANCELLED));

        $this->assertTrue(TicketStatus::PUBLISHED->isPurchasable());
        $this->assertFalse(TicketStatus::DRAFT->isPurchasable());
        $this->assertFalse(TicketStatus::SOLD_OUT->isPurchasable());
    }
}
