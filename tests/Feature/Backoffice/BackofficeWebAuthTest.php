<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use App\Models\User;
use App\Notifications\BackofficeResetPasswordNotification;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeWebAuthTest extends TestCase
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

    public function test_unauthenticated_or_customer_session_visiting_backoffice_redirects_to_backoffice_login(): void
    {
        $this->get('/backoffice')
            ->assertRedirect('/backoffice/login');

        // Customer logged into 'web' guard is still strictly treated as guest on 'admin' guard
        $customer = User::factory()->admin()->create([
            'email' => 'customer@example.com',
            'password' => 'password',
        ]);

        $this->actingAs($customer, 'web')
            ->get('/backoffice')
            ->assertRedirect('/backoffice/login');

        // Customer credentials cannot log into /backoffice/login
        $this->from('/backoffice/login')
            ->post('/backoffice/login', [
                'email' => 'customer@example.com',
                'password' => 'password',
            ])
            ->assertRedirect('/backoffice/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest(Admin::GUARD_NAME);
    }

    public function test_admin_can_login_with_remember_me_access_stateful_api_and_logout(): void
    {
        $this->get('/backoffice/login')
            ->assertOk()
            ->assertSee('Sign In To Backoffice')
            ->assertSee('Remember Me')
            ->assertSee('Forgot Password?');

        $loginResponse = $this->post('/backoffice/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'password',
            'remember' => '1',
        ]);

        $loginResponse->assertRedirect('/backoffice');

        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();
        $this->assertAuthenticatedAs($superAdmin, Admin::GUARD_NAME);
        $this->assertNotEmpty($superAdmin->remember_token);
        $this->assertNotEmpty($superAdmin->last_login_at);

        // Remember recaller cookie is queued on guard 'admin'
        $recallerName = Auth::guard(Admin::GUARD_NAME)->getRecallerName();
        $loginResponse->assertCookie($recallerName);

        // Stateful admin session can call Backoffice REST API without Bearer token
        $this->getJson('/api/v1/backoffice/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'superadmin@ticketbooking.test');

        // Logout clears admin guard session
        $this->post('/backoffice/logout')
            ->assertRedirect('/backoffice/login');

        $this->assertGuest(Admin::GUARD_NAME);
    }

    public function test_sidebar_dynamically_shows_and_hides_menus_by_role_and_permissions(): void
    {
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();
        $operatorAdmin = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        // Super Admin sees RBAC & System / Monitoring (Telescope + Totem)
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->get('/backoffice')
            ->assertOk()
            ->assertSee('Roles &amp; Permissions', false)
            ->assertSee('Administrators')
            ->assertSee('System / Monitoring')
            ->assertSee('Laravel Telescope')
            ->assertSee('Cronjobs / Totem');

        Auth::forgetGuards();

        // Standard Operator Admin sees operational items, NOT RBAC or System / Monitoring
        $this->actingAs($operatorAdmin, Admin::GUARD_NAME)
            ->get('/backoffice')
            ->assertOk()
            ->assertSee('Tickets')
            ->assertSee('Orders')
            ->assertSee('Payments')
            ->assertSee('Users')
            ->assertSee('Customers')
            ->assertDontSee('Roles &amp; Permissions', false)
            ->assertDontSee('Administrators')
            ->assertDontSee('System / Monitoring')
            ->assertDontSee('Laravel Telescope')
            ->assertDontSee('Cronjobs / Totem');
    }

    public function test_forgot_and_reset_password_flow_uses_isolated_admins_password_broker(): void
    {
        Notification::fake();

        $admin = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        $this->get('/backoffice/forgot-password')
            ->assertOk()
            ->assertSee('Forgotten Password?');

        $this->from('/backoffice/forgot-password')
            ->post('/backoffice/forgot-password', [
                'email' => $admin->email,
            ])
            ->assertRedirect('/backoffice/forgot-password')
            ->assertSessionHas('status');

        // Token must exist in admin_password_reset_tokens and NOT in customer password_reset_tokens
        $this->assertSame(1, DB::table('admin_password_reset_tokens')->where('email', $admin->email)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $capturedToken = '';
        Notification::assertSentTo(
            $admin,
            BackofficeResetPasswordNotification::class,
            function (BackofficeResetPasswordNotification $notification) use (&$capturedToken): bool {
                $capturedToken = $notification->token;

                return ! blank($capturedToken);
            },
        );

        $this->get("/backoffice/reset-password/{$capturedToken}?email=".urlencode($admin->email))
            ->assertOk()
            ->assertSee('Reset Administrator Password');

        $this->post('/backoffice/reset-password', [
            'token' => $capturedToken,
            'email' => $admin->email,
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ])->assertRedirect('/backoffice/login')
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('NewSecurePass123!', $admin->fresh()->password));
        $this->assertSame(0, DB::table('admin_password_reset_tokens')->where('email', $admin->email)->count());
    }

    public function test_unauthenticated_access_redirects_to_login_and_returns_to_intended_previous_page_after_login(): void
    {
        // 1. Chưa login truy cập sub-route bất kỳ của /backoffice -> redirect về /backoffice/login, login xong quay lại đúng URL trước đó
        $this->get('/backoffice/tickets?status=published')
            ->assertRedirect('/backoffice/login');

        $this->post('/backoffice/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'password',
        ])->assertRedirect('/backoffice/tickets?status=published');

        $this->post('/backoffice/logout')->assertRedirect('/backoffice/login');
        Auth::forgetGuards();

        // 2. Hỗ trợ ?redirect= (vd khi hết hạn session AJAX) và vẫn giữ được URL trước đó kể cả sau 1 lần nhập sai mật khẩu
        $this->get('/backoffice/login?redirect='.urlencode('/backoffice/orders?page=2'))
            ->assertOk()
            ->assertSee('value="/backoffice/orders?page=2"', false);

        $this->from('/backoffice/login')
            ->post('/backoffice/login', [
                'email' => 'superadmin@ticketbooking.test',
                'password' => 'wrong-password',
                'redirect' => '/backoffice/orders?page=2',
            ])
            ->assertRedirect('/backoffice/login')
            ->assertSessionHasErrors('email');

        $this->post('/backoffice/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'password',
            'redirect' => '/backoffice/orders?page=2',
        ])->assertRedirect('/backoffice/orders?page=2');

        $this->post('/backoffice/logout')->assertRedirect('/backoffice/login');
        Auth::forgetGuards();

        // 3. Chống Open Redirect ra domain ngoài hoặc vòng lặp /backoffice/logout -> fallback an toàn về /backoffice
        $this->post('/backoffice/login', [
            'email' => 'superadmin@ticketbooking.test',
            'password' => 'password',
            'redirect' => 'https://evil.example.com/phish',
        ])->assertRedirect('/backoffice');
    }
}
