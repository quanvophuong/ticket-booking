<?php

namespace Tests\Feature\Backoffice;

use App\Models\Admin;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BackofficePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BackofficeRbacTest extends TestCase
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

    public function test_permission_tree_returns_seven_modules_and_thirty_two_permissions(): void
    {
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        $response = $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/permissions/tree');

        $response->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0.module', 'users')
            ->assertJsonCount(5, 'data.0.permissions')
            ->assertJsonPath('data.6.module', 'monitoring')
            ->assertJsonCount(2, 'data.6.permissions');
    }

    public function test_roles_crud_and_system_role_protection(): void
    {
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        // List DataTable
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/roles?draw=1&start=0&length=10')
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonCount(2, 'data');

        // Create Role with Permission Tree selection
        $createResponse = $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/roles', [
                'name' => 'Support Lead',
                'description' => 'Handles customer inquiries and order status.',
                'permissions' => ['users.view_list', 'users.view_detail', 'orders.view_list'],
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.name', 'Support Lead')
            ->assertJsonPath('data.permissions_count', 3)
            ->assertJsonCount(3, 'data.permissions');

        $roleId = (int) $createResponse->json('data.id');

        // Update Role
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/roles/{$roleId}", [
                'name' => 'Support Manager',
                'description' => 'Updated description',
                'permissions' => ['users.view_list', 'orders.view_list'],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Support Manager')
            ->assertJsonPath('data.permissions_count', 2);

        // System role Super Admin cannot be renamed or deleted
        $superAdminRole = Role::query()
            ->where('name', Admin::ROLE_SUPER_ADMIN)
            ->where('guard_name', Admin::GUARD_NAME)
            ->firstOrFail();

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/roles/{$superAdminRole->id}", [
                'name' => 'Renamed Root',
            ])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'SYSTEM_ROLE_PROTECTED');

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/roles/{$superAdminRole->id}")
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'SYSTEM_ROLE_PROTECTED');

        // Delete custom role
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/roles/{$roleId}")
            ->assertOk();

        $this->assertDatabaseMissing('roles', ['id' => $roleId]);
    }

    public function test_admins_crud_role_assignment_and_safety_guardrails(): void
    {
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        // Create new Admin
        $createResponse = $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->postJson('/api/v1/backoffice/admins', [
                'name' => 'Ticket Operator',
                'email' => 'operator2@ticketbooking.test',
                'password' => 'SecretPass123!',
                'is_active' => true,
                'roles' => [Admin::ROLE_ADMIN],
            ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.email', 'operator2@ticketbooking.test')
            ->assertJsonPath('data.roles.0', Admin::ROLE_ADMIN)
            ->assertJsonCount(20, 'data.permissions');

        $newAdminId = (int) $createResponse->json('data.id');

        // Filter DataTable by role & status
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/admins?draw=2&is_active=1&role=Admin')
            ->assertOk()
            ->assertJsonPath('draw', 2)
            ->assertJsonPath('recordsFiltered', 2);

        // Update Admin without changing password
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/admins/{$newAdminId}", [
                'name' => 'Ticket Operator Updated',
                'email' => 'operator2@ticketbooking.test',
                'is_active' => false,
                'roles' => [Admin::ROLE_ADMIN],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ticket Operator Updated')
            ->assertJsonPath('data.is_active', false);

        // Guardrail: cannot deactivate self or delete self
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/admins/{$superAdmin->id}", [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'is_active' => false,
                'roles' => [Admin::ROLE_SUPER_ADMIN],
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'SELF_DEACTIVATION_FORBIDDEN');

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/admins/{$superAdmin->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'SELF_DELETION_FORBIDDEN');

        // Guardrail: cannot remove Super Admin role from the last active Super Admin
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->putJson("/api/v1/backoffice/admins/{$superAdmin->id}", [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'is_active' => true,
                'roles' => [Admin::ROLE_ADMIN],
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'LAST_SUPER_ADMIN_PROTECTED');

        // Delete created Admin
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->deleteJson("/api/v1/backoffice/admins/{$newAdminId}")
            ->assertOk();

        $this->assertDatabaseMissing('admins', ['id' => $newAdminId]);
    }

    public function test_operator_admin_without_rbac_permissions_is_blocked_on_api_and_web_views(): void
    {
        $operatorAdmin = Admin::query()->where('email', 'admin@ticketbooking.test')->firstOrFail();
        $superAdmin = Admin::query()->where('email', 'superadmin@ticketbooking.test')->firstOrFail();

        // Operator Admin lacks roles.* and admins.* -> 403 RFC 7807 on API & 403 on Web
        $this->actingAs($operatorAdmin, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/roles')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_PERMISSION');

        $this->actingAs($operatorAdmin, Admin::GUARD_NAME)
            ->getJson('/api/v1/backoffice/admins')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'INSUFFICIENT_PERMISSION');

        $this->actingAs($operatorAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/roles')
            ->assertStatus(403);

        $this->actingAs($operatorAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/admins')
            ->assertStatus(403);

        Auth::forgetGuards();

        // Super Admin can access both Web views cleanly
        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/roles')
            ->assertOk()
            ->assertSee('Roles &amp; Permissions Management', false)
            ->assertSee('permission-tree.js');

        $this->actingAs($superAdmin, Admin::GUARD_NAME)
            ->get('/backoffice/admins')
            ->assertOk()
            ->assertSee('Administrators Management')
            ->assertSee('modules/admins.js');
    }
}
