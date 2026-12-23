<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contracts\RedisStockServiceInterface;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeOrdersAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            BackofficePermissionSeeder::class,
            AdminSeeder::class,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        Redis::connection()->flushdb();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createTicket(array $overrides = []): Ticket
    {
        return Ticket::query()->create(array_merge([
            'title' => 'Concert Ticket '.uniqid(),
            'description' => 'Live event ticket',
            'venue' => 'Main Arena',
            'event_date' => now()->addDays(14),
            'price' => 250000,
            'total_stock' => 100,
            'available_stock' => 100,
            'sale_start_at' => now()->subDay(),
            'sale_end_at' => now()->addDays(10),
            'status' => Ticket::STATUS_PUBLISHED,
        ], $overrides));
    }

    public function test_orders_datatable_has_zero_n_plus_one_and_supports_filters(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $user = User::factory()->create(['name' => 'Order Customer', 'email' => 'ordercust@example.com']);
        $ticket = $this->createTicket();

        for ($i = 0; $i < 10; $i++) {
            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => $i % 2 === 0 ? Order::STATUS_PAID : Order::STATUS_PENDING,
                'total_amount' => 250000,
            ]);
            $order->items()->create([
                'ticket_id' => $ticket->id,
                'quantity' => 1,
                'unit_price' => 250000,
                'subtotal' => 250000,
            ]);
            $order->payments()->create([
                'payment_method' => 'bank_transfer',
                'transaction_ref' => 'TX-TEST-'.$i,
                'amount' => 250000,
                'status' => Payment::STATUS_COMPLETED,
                'paid_at' => now(),
            ]);
        }

        // Warm up Sanctum/Spatie permission cache before counting queries
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/orders?draw=1&length=10')
            ->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/orders?draw=2&length=10&status=paid&search[value]=Order+Customer');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertJsonPath('draw', 2)
            ->assertJsonPath('recordsTotal', 10)
            ->assertJsonPath('recordsFiltered', 5);

        // Constant query count regardless of 10 rows (count + orders + users + items + tickets + payments)
        $this->assertLessThanOrEqual(8, count($queries), 'Expected eager-loaded constant query count without N+1.');
    }

    public function test_create_update_and_delete_order_manages_stock_atomically(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $user = User::factory()->create();
        $ticket = $this->createTicket([
            'price' => 150000,
            'total_stock' => 10,
            'available_stock' => 10,
        ]);

        // 1. Insufficient stock returns RFC 7807 409
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/orders', [
                'user_id' => $user->id,
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 15],
                ],
            ])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_STOCK');

        // 2. Create order consuming all 10 tickets -> ticket becomes sold_out
        $createRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/orders', [
                'user_id' => $user->id,
                'status' => Order::STATUS_PENDING,
                'payment_method' => 'bank_transfer',
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 10],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 1500000)
            ->assertJsonPath('data.status', Order::STATUS_PENDING);

        $orderId = (int) $createRes->json('data.id');
        $ticket->refresh();
        $this->assertSame(0, $ticket->available_stock);
        $this->assertSame(Ticket::STATUS_SOLD_OUT, $ticket->status);

        // 3. Cancel order -> atomically restores 10 tickets and flips ticket back to published
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/orders/{$orderId}", [
                'status' => Order::STATUS_CANCELLED,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_CANCELLED);

        $ticket->refresh();
        $this->assertSame(10, $ticket->available_stock);
        $this->assertSame(Ticket::STATUS_PUBLISHED, $ticket->status);

        // 4. Reactivate to paid -> deducts stock again
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/orders/{$orderId}", [
                'status' => Order::STATUS_PAID,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_PAID);

        $ticket->refresh();
        $this->assertSame(0, $ticket->available_stock);

        // 5. Delete active order -> restores stock atomically before deleting
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/orders/{$orderId}")
            ->assertOk();

        $ticket->refresh();
        $this->assertSame(10, $ticket->available_stock);
        $this->assertSame(Ticket::STATUS_PUBLISHED, $ticket->status);
        $this->assertDatabaseMissing('orders', ['id' => $orderId]);
    }

    public function test_payments_crud_synchronizes_order_status_and_stock(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $user = User::factory()->create();
        $ticket = $this->createTicket([
            'price' => 200000,
            'total_stock' => 20,
            'available_stock' => 20,
        ]);

        // Create pending order (consumes 2 tickets -> 18 left)
        $orderRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/orders', [
                'user_id' => $user->id,
                'status' => Order::STATUS_PENDING,
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 2]],
            ])
            ->assertCreated();

        $orderId = (int) $orderRes->json('data.id');
        $paymentId = (int) $orderRes->json('data.payments.0.id');

        // Update payment to completed -> sets paid_at & syncs order to paid
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/payments/{$paymentId}", [
                'status' => Payment::STATUS_COMPLETED,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_COMPLETED);

        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => Order::STATUS_PAID]);
        $this->assertNotNull(Payment::query()->findOrFail($paymentId)->paid_at);

        // Refund payment -> cancels order & restores stock to 20
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/payments/{$paymentId}", [
                'status' => Payment::STATUS_REFUNDED,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_REFUNDED);

        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => Order::STATUS_CANCELLED]);
        $this->assertSame(20, $ticket->refresh()->available_stock);

        // Payments DataTable
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/payments?draw=1&status=refunded')
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.id', $paymentId);
    }

    public function test_dashboard_summary_and_permissions_are_enforced(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = $this->createTicket([
            'price' => 300000,
            'total_stock' => 50,
            'available_stock' => 50,
        ]);

        $orderRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/orders', [
                'user_id' => $user->id,
                'status' => Order::STATUS_PAID,
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 2]],
            ])
            ->assertCreated();

        $orderId = (int) $orderRes->json('data.id');

        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.tickets.published', 1)
            ->assertJsonPath('data.tickets.total_available_stock', 48)
            ->assertJsonPath('data.orders.total', 1)
            ->assertJsonPath('data.orders.paid', 1)
            ->assertJsonPath('data.payments.total_revenue', 600000)
            ->assertJsonPath('data.users.total_customers', 1);

        // Web pages render cleanly for authorized admin
        $this->actingAs($operator, Admin::GUARD_NAME)->get('/backoffice')->assertOk();
        $this->actingAs($operator, Admin::GUARD_NAME)->get('/backoffice/orders')->assertOk();
        $this->actingAs($operator, Admin::GUARD_NAME)->get("/backoffice/orders/{$orderId}")->assertOk();
        $this->actingAs($operator, Admin::GUARD_NAME)->get('/backoffice/payments')->assertOk();

        // Admin without orders/payments permissions is blocked (403)
        $limitedRole = Role::create(['name' => 'Tickets Only', 'guard_name' => Admin::GUARD_NAME]);
        $limitedRole->givePermissionTo(['tickets.view_list']);
        $limitedAdmin = Admin::factory()->create();
        $limitedAdmin->assignRole($limitedRole);

        $this->actingAs($limitedAdmin, Admin::GUARD_NAME)->getJson('/api/v1/backoffice/orders')->assertForbidden();
        $this->actingAs($limitedAdmin, Admin::GUARD_NAME)->getJson('/api/v1/backoffice/payments')->assertForbidden();
        $this->actingAs($limitedAdmin, Admin::GUARD_NAME)->get('/backoffice/orders')->assertForbidden();
        $this->actingAs($limitedAdmin, Admin::GUARD_NAME)->get('/backoffice/payments')->assertForbidden();
    }

    public function test_backoffice_order_and_payment_mutations_sync_redis_stock_and_ticket_cache(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $ticket = $this->createTicket([
            'price' => 100000,
            'total_stock' => 10,
            'available_stock' => 10,
        ]);

        // Warm ticket detail cache & Redis stock key (simulating active flash-sale ticket)
        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 10);
        app(RedisStockServiceInterface::class)->syncTicketStock($ticket->id, 10);

        // Create paid order in Backoffice -> syncs Redis stock to 6 and invalidates cache
        $orderRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/orders', [
                'user_id' => $user->id,
                'status' => Order::STATUS_PAID,
                'items' => [['ticket_id' => $ticket->id, 'quantity' => 4]],
            ])
            ->assertCreated();

        $orderId = (int) $orderRes->json('data.id');
        $paymentId = (int) $orderRes->json('data.payments.0.id');

        $this->assertSame('6', (string) Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));
        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 6);

        // Paid -> Cancelled in Backoffice syncs Payment to refunded & restores Redis stock to 10
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/orders/{$orderId}", ['status' => Order::STATUS_CANCELLED])
            ->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => Payment::STATUS_REFUNDED]);
        $this->assertSame('10', (string) Redis::connection()->get("tb:tickets:stock:{$ticket->id}"));
        $this->getJson("/api/v1/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.available_stock', 10);

        // If ticket becomes draft, reactivating cancelled order is blocked (409 TICKET_NOT_AVAILABLE)
        $ticket->update(['status' => Ticket::STATUS_DRAFT]);
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/orders/{$orderId}", ['status' => Order::STATUS_PAID])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'TICKET_NOT_AVAILABLE');
    }
}
