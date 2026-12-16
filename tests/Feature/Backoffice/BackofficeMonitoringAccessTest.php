<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeMonitoringAccessTest extends TestCase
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

    public function test_guest_is_redirected_to_backoffice_login_for_totem(): void
    {
        $this->get('/totem')->assertRedirect('/backoffice/login');
    }

    public function test_customer_user_cannot_access_totem_or_telescope_gate(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $this->actingAs($customer, 'web')->get('/totem')->assertRedirect('/backoffice/login');
        $this->assertFalse(Gate::forUser($customer)->allows('viewTelescope'));
    }

    public function test_regular_admin_is_forbidden_from_totem_and_telescope_gate(): void
    {
        $operator = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();

        $this->actingAs($operator, Admin::GUARD_NAME)->get('/totem')->assertForbidden();
        $this->assertFalse(Gate::forUser($operator)->allows('viewTelescope'));
    }

    public function test_super_admin_can_access_totem_and_passes_telescope_gate(): void
    {
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewTelescope'));
        $this->assertContains('admin.auth', config('telescope.middleware', []));
        $this->assertContains('admin.auth', config('totem.web.middleware', []));

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->get('/totem')
            ->assertRedirect(route('totem.tasks.all'));

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->get('/totem/tasks')
            ->assertOk();
    }
}
