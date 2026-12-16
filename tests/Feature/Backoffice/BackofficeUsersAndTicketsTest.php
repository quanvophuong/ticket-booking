<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeUsersAndTicketsTest extends TestCase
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
    }

    public function test_users_datatable_search_filter_sort_and_crud(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        User::factory()->create([
            'name' => 'Alice Wonderland',
            'email' => 'alice@example.com',
            'role' => User::ROLE_CUSTOMER,
            'email_verified_at' => now(),
        ]);

        User::factory()->unverified()->create([
            'name' => 'Bob Builder',
            'email' => 'bob@example.com',
            'role' => User::ROLE_CUSTOMER,
        ]);

        // Server-side DataTable search & filter
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/users?draw=1&search[value]=Alice&verified=1')
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.email', 'alice@example.com')
            ->assertJsonPath('data.0.is_verified', true);

        // Create User
        $createRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/users', [
                'name' => 'Charlie Nguyen',
                'email' => 'charlie@example.com',
                'password' => 'SecretPass123!',
                'role' => User::ROLE_CUSTOMER,
                'is_verified' => false,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.email', 'charlie@example.com')
            ->assertJsonPath('data.is_verified', false);

        $userId = (int) $createRes->json('data.id');

        // Show & Update User without changing password
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson("/api/v1/backoffice/users/{$userId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Charlie Nguyen');

        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/users/{$userId}", [
                'name' => 'Charlie Updated',
                'email' => 'charlie@example.com',
                'role' => User::ROLE_CUSTOMER,
                'is_verified' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Charlie Updated')
            ->assertJsonPath('data.is_verified', true);

        $this->assertTrue(Hash::check('SecretPass123!', User::query()->findOrFail($userId)->password));

        // Delete User
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/users/{$userId}")
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $userId]);
    }

    public function test_tickets_datatable_crud_and_restrict_delete_returns_rfc7807_ticket_in_use(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        $ticketUsed = Ticket::query()->create([
            'title' => 'Hanoi Symphony Gala',
            'venue' => 'Opera House',
            'price' => 1200000,
            'total_stock' => 100,
            'available_stock' => 98,
            'sale_start_at' => now()->subDay(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $customer = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'total_amount' => 2400000,
            'status' => Order::STATUS_PAID,
        ]);
        $order->items()->create([
            'ticket_id' => $ticketUsed->id,
            'quantity' => 2,
            'unit_price' => 1200000,
            'subtotal' => 2400000,
        ]);

        // Create standalone ticket
        $createRes = $this->actingAs($operator, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/tickets', [
                'title' => 'Da Nang Rock Fest',
                'venue' => 'Ariyana Center',
                'price' => 500000,
                'total_stock' => 200,
                'sale_start_at' => now()->toIso8601String(),
                'status' => Ticket::STATUS_PUBLISHED,
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.title', 'Da Nang Rock Fest')
            ->assertJsonPath('data.available_stock', 200);

        $newTicketId = (int) $createRes->json('data.id');

        // Filter & sort DataTable (with single-input date_range + status + search)
        $fromDate = now()->subDay()->format('Y-m-d');
        $toDate = now()->addDay()->format('Y-m-d');
        $dateRange = urlencode("{$fromDate} - {$toDate}");

        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson("/api/v1/backoffice/tickets?draw=3&status=published&search[value]=Rock&date_range={$dateRange}&sort_by=price&sort_dir=asc")
            ->assertOk()
            ->assertJsonPath('draw', 3)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.id', $newTicketId);

        // Update Ticket
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/tickets/{$newTicketId}", [
                'title' => 'Da Nang Rock Fest VIP',
                'venue' => 'Ariyana Center',
                'price' => 750000,
                'total_stock' => 250,
                'available_stock' => 240,
                'sale_start_at' => now()->toIso8601String(),
                'status' => Ticket::STATUS_PUBLISHED,
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Da Nang Rock Fest VIP')
            ->assertJsonPath('data.available_stock', 240);

        // Delete unused ticket succeeds
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/tickets/{$newTicketId}")
            ->assertOk();

        $this->assertDatabaseMissing('tickets', ['id' => $newTicketId]);

        // Delete ticket referenced by order_items returns 409 TICKET_IN_USE (RFC 7807)
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/tickets/{$ticketUsed->id}")
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'TICKET_IN_USE');
    }

    public function test_users_and_tickets_web_and_api_enforce_spatie_permissions(): void
    {
        $viewerRole = Role::query()->create([
            'name' => 'Read Only Viewer',
            'guard_name' => Admin::GUARD_NAME,
            'is_system' => false,
        ]);
        $viewerRole->syncPermissions(['users.view_list']);

        $viewerAdmin = Admin::factory()->create();
        $viewerAdmin->assignRole($viewerRole);

        // Allowed on users list, blocked on tickets & user creation
        $this->actingAs($viewerAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/users')
            ->assertOk()
            ->assertSee('Customers Management')
            ->assertSee('modules/users.js');

        $this->actingAs($viewerAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/tickets')
            ->assertStatus(403);

        $this->actingAs($viewerAdmin, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/users', [
                'name' => 'Blocked',
                'email' => 'blocked@example.com',
                'password' => 'password123',
            ])
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_PERMISSION');

        Auth::forgetGuards();

        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $this->actingAs($operator, Admin::GUARD_NAME)
            ->get('/backoffice/tickets')
            ->assertOk()
            ->assertSee('Ticket Inventory Management')
            ->assertSee('modules/tickets.js');
    }

    public function test_customer_orders_endpoint_returns_eager_loaded_orders_for_specific_user(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();

        $ticket = Ticket::query()->create([
            'title' => 'Customer Order Concert',
            'price' => 450000,
            'total_stock' => 50,
            'available_stock' => 48,
            'sale_start_at' => now()->subDay(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $paidOrder = Order::query()->create([
            'user_id' => $customer->id,
            'total_amount' => 900000,
            'status' => Order::STATUS_PAID,
        ]);
        $paidOrder->items()->create([
            'ticket_id' => $ticket->id,
            'quantity' => 2,
            'unit_price' => 450000,
            'subtotal' => 900000,
        ]);
        $paidOrder->payments()->create([
            'payment_method' => 'momo',
            'amount' => 900000,
            'status' => 'completed',
            'paid_at' => now(),
        ]);

        Order::query()->create([
            'user_id' => $otherCustomer->id,
            'total_amount' => 450000,
            'status' => Order::STATUS_PAID,
        ]);

        $this->actingAs($operator, Admin::GUARD_NAME)
            ->getJson("/api/v1/backoffice/users/{$customer->id}/orders?draw=1&status=paid")
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.id', $paidOrder->id)
            ->assertJsonPath('data.0.items.0.ticket.title', 'Customer Order Concert')
            ->assertJsonPath('data.0.payments.0.payment_method', 'momo');
    }
}
