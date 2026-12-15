<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeAuthAndGuardIsolationTest extends TestCase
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

    public function test_super_admin_and_admin_can_login_fetch_profile_with_permissions_and_logout(): void
    {
        $superLogin = $this->postJson('/api/v1/backoffice/auth/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'password',
        ]);

        $superLogin->assertOk()
            ->assertJsonPath('data.admin.email', 'superadmin@ticketbooking.test')
            ->assertJsonPath('data.admin.is_super_admin', true)
            ->assertJsonPath('data.admin.roles.0', Admin::ROLE_SUPER_ADMIN)
            ->assertJsonCount(32, 'data.admin.permissions')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 28800);

        $superToken = (string) $superLogin->json('data.access_token');
        $this->assertNotEmpty(Admin::query()->where('email', 'superadmin@ticketbooking.test')->value('last_login_at'));

        $this->withToken($superToken)
            ->getJson('/api/v1/backoffice/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'superadmin@ticketbooking.test')
            ->assertJsonCount(32, 'data.permissions');

        $this->withToken($superToken)
            ->postJson('/api/v1/backoffice/auth/logout')
            ->assertOk();

        // Standard Operator Admin receives 20 permissions
        Auth::forgetGuards();

        $adminLogin = $this->postJson('/api/v1/backoffice/auth/login', [
            'email' => 'admin@ticketbooking.test',
            'password' => 'password',
        ]);

        $adminLogin->assertOk()
            ->assertJsonPath('data.admin.is_super_admin', false)
            ->assertJsonPath('data.admin.roles.0', Admin::ROLE_ADMIN)
            ->assertJsonCount(20, 'data.admin.permissions');
    }

    public function test_inactive_admin_is_blocked_on_login_and_when_using_existing_token(): void
    {
        $inactiveAdmin = Admin::factory()->inactive()->create([
            'email' => 'inactive@ticketbooking.test',
        ]);

        $this->postJson('/api/v1/backoffice/auth/login', [
            'email' => 'inactive@ticketbooking.test',
            'password' => 'password',
        ])->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'ADMIN_INACTIVE');

        // Active admin logs in, then gets deactivated -> existing token is rejected
        $activeAdmin = Admin::factory()->create([
            'email' => 'toggle@ticketbooking.test',
        ]);
        $activeAdmin->assignRole(Admin::ROLE_ADMIN);

        $token = $activeAdmin->createToken('backoffice-api-token', ['backoffice'])->plainTextToken;
        $activeAdmin->update(['is_active' => false]);

        $this->withToken($token)
            ->getJson('/api/v1/backoffice/auth/me')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'ADMIN_INACTIVE');
    }

    public function test_customer_user_and_token_are_strictly_isolated_from_backoffice_api(): void
    {
        $customer = User::factory()->admin()->create([
            'email' => 'customer.admin@example.com',
            'password' => 'password',
        ]);

        // Customer account (even with users.role = admin) cannot log into Backoffice
        $this->postJson('/api/v1/backoffice/auth/login', [
            'email' => 'customer.admin@example.com',
            'password' => 'password',
        ])->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        // Valid Sanctum Bearer token belonging to App\Models\User must be rejected by admin.api
        $customerToken = $customer->createToken('api-token', ['admin'])->plainTextToken;

        $this->withToken($customerToken)
            ->getJson('/api/v1/backoffice/auth/me')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'ADMIN_GUARD_REQUIRED');
    }

    public function test_spatie_permission_middleware_and_super_admin_gate_before_enforce_rbac(): void
    {
        Route::middleware(['api', 'admin.api', 'permission:roles.delete'])
            ->get('/api/v1/backoffice/_test-rbac', fn () => response()->json(['ok' => true]));

        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();
        $operatorAdmin = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        $superToken = $superAdmin->createToken('backoffice-api-token', ['backoffice'])->plainTextToken;
        $operatorToken = $operatorAdmin->createToken('backoffice-api-token', ['backoffice'])->plainTextToken;

        // Super Admin passes via Gate::before + role permissions
        $this->withToken($superToken)
            ->getJson('/api/v1/backoffice/_test-rbac')
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Standard Admin lacks roles.delete -> 403 RFC 7807 INSUFFICIENT_PERMISSION
        Auth::forgetGuards();
        $this->withToken($operatorToken)
            ->getJson('/api/v1/backoffice/_test-rbac')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_PERMISSION');

        // Grant roles.delete directly -> Admin now passes
        $operatorAdmin->givePermissionTo('roles.delete');
        Auth::forgetGuards();

        $this->withToken($operatorToken)
            ->getJson('/api/v1/backoffice/_test-rbac')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_backoffice_login_is_rate_limited_after_five_attempts(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/backoffice/auth/login', [
                'email' => 'superadmin@ticketbooking.test',
                'password' => 'wrong-password',
            ])->assertStatus(401)
                ->assertHeader('X-RateLimit-Limit', '5');
        }

        $throttled = $this->postJson('/api/v1/backoffice/auth/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'wrong-password',
        ]);

        $throttled->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertJsonPath('error_code', 'RATE_LIMIT_EXCEEDED');

        $this->assertNotEmpty($throttled->headers->get('Retry-After'));
    }
}
