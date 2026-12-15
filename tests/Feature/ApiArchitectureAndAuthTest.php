<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ApiArchitectureAndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_register_login_me_and_logout_flow(): void
    {
        $registerResponse = $this->postJson('/api/v1/auth/register', [
            'name' => 'Nguyen Van A',
            'email' => 'nguyenvana@example.com',
            'password' => 'password123',
        ]);

        $registerResponse->assertStatus(201)
            ->assertJsonPath('data.user.email', 'nguyenvana@example.com')
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER)
            ->assertJsonPath('data.expires_in', 28800)
            ->assertJsonStructure([
                'message',
                'data' => ['user', 'access_token', 'token_type', 'expires_in', 'expires_at'],
                'meta' => ['timestamp'],
            ]);

        $loginFail = $this->postJson('/api/v1/auth/login', [
            'email' => 'nguyenvana@example.com',
            'password' => 'wrong-password',
        ]);

        $loginFail->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 401)
            ->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        $loginOk = $this->postJson('/api/v1/auth/login', [
            'email' => 'nguyenvana@example.com',
            'password' => 'password123',
        ]);

        $loginOk->assertOk();
        $token = $loginOk->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'nguyenvana@example.com');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }

    public function test_access_token_expires_after_eight_hours(): void
    {
        User::factory()->create([
            'email' => 'expiry@example.com',
            'password' => 'password123',
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'expiry@example.com',
            'password' => 'password123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('data.expires_in', 28800);

        $token = (string) $loginResponse->json('data.access_token');

        // Sau 7 giờ 59 phút: token vẫn còn hiệu lực
        $this->travel(479)->minutes();
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'expiry@example.com');

        // Sau tổng cộng 8 giờ 01 phút: token hết hạn -> trả 401 chuẩn RFC 7807
        $this->travel(2)->minutes();
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 401);
    }

    public function test_rbac_blocks_customer_and_allows_admin_on_admin_routes(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $admin = User::factory()->admin()->create();

        $payload = [
            'title' => 'VIP Concert Ticket',
            'price' => 1500000,
            'total_stock' => 100,
            'sale_start_at' => now()->subHour()->toIso8601String(),
            'status' => Ticket::STATUS_PUBLISHED,
        ];

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/admin/tickets', $payload)
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Forbidden')
            ->assertJsonPath('status', 403);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/tickets', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'VIP Concert Ticket')
            ->assertJsonPath('data.available_stock', 100);
    }

    public function test_ticket_list_supports_status_filter_and_cursor_pagination(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            Ticket::query()->create([
                'title' => "Published Event {$i}",
                'price' => 500000,
                'total_stock' => 50,
                'available_stock' => 50,
                'sale_start_at' => now()->subHours(5 - $i),
                'status' => Ticket::STATUS_PUBLISHED,
            ]);
        }

        Ticket::query()->create([
            'title' => 'Draft Event',
            'price' => 300000,
            'total_stock' => 50,
            'available_stock' => 50,
            'sale_start_at' => now()->addDay(),
            'status' => Ticket::STATUS_DRAFT,
        ]);

        $page1 = $this->getJson('/api/v1/tickets?status=published&per_page=2');
        $page1->assertOk()
            ->assertJsonCount(2, 'data');

        $nextCursor = $page1->json('meta.next_cursor');
        $this->assertNotEmpty($nextCursor);

        $page2 = $this->getJson('/api/v1/tickets?status=published&per_page=2&cursor=' . urlencode($nextCursor));
        $page2->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_order_placement_deducts_stock_in_transaction_and_returns_rfc7807_on_insufficient_stock(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $ticket = Ticket::query()->create([
            'title' => 'Rock Night',
            'price' => 250000,
            'total_stock' => 5,
            'available_stock' => 5,
            'sale_start_at' => now()->subHour(),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $orderResponse = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 3],
                ],
                'payment_method' => 'momo',
            ], ['Idempotency-Key' => 'idem-test-001']);

        $orderResponse->assertStatus(201)
            ->assertJsonPath('data.total_amount', 750000)
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonPath('data.payments.0.payment_method', 'momo');

        $this->assertSame(2, $ticket->fresh()->available_stock);

        // Gửi lại cùng Idempotency-Key không được trừ tồn kho lần 2
        $duplicateResponse = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 3],
                ],
                'payment_method' => 'momo',
            ], ['Idempotency-Key' => 'idem-test-001']);

        $duplicateResponse->assertStatus(201)
            ->assertJsonPath('data.id', $orderResponse->json('data.id'));
        $this->assertSame(2, $ticket->fresh()->available_stock);

        // Đặt vượt quá tồn kho còn lại -> trả lỗi 409 theo chuẩn RFC 7807
        $overOrder = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders', [
                'items' => [
                    ['ticket_id' => $ticket->id, 'quantity' => 5],
                ],
                'payment_method' => 'momo',
            ]);

        $overOrder->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 409)
            ->assertJsonPath('error_code', 'INSUFFICIENT_STOCK');
    }
}
