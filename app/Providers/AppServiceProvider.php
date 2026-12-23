<?php

namespace App\Providers;

use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use App\Repositories\Contracts\RoleRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentAdminRepository;
use App\Repositories\Eloquent\EloquentOrderRepository;
use App\Repositories\Eloquent\EloquentPaymentRepository;
use App\Repositories\Eloquent\EloquentPermissionRepository;
use App\Repositories\Eloquent\EloquentRoleRepository;
use App\Repositories\Eloquent\EloquentTicketRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use App\Services\AuthService;
use App\Services\Backoffice\AdminService;
use App\Services\Backoffice\BackofficeAuthService;
use App\Services\Backoffice\BackofficeOrderService;
use App\Services\Backoffice\BackofficePaymentService;
use App\Services\Backoffice\BackofficeTicketService;
use App\Services\Backoffice\BackofficeUserService;
use App\Services\Backoffice\DashboardService;
use App\Services\Backoffice\RoleService;
use App\Services\Contracts\AdminServiceInterface;
use App\Services\Contracts\AuthServiceInterface;
use App\Services\Contracts\BackofficeAuthServiceInterface;
use App\Services\Contracts\BackofficeOrderServiceInterface;
use App\Services\Contracts\BackofficePaymentServiceInterface;
use App\Services\Contracts\BackofficeTicketServiceInterface;
use App\Services\Contracts\BackofficeUserServiceInterface;
use App\Services\Contracts\DashboardServiceInterface;
use App\Services\Contracts\OrderServiceInterface;
use App\Services\Contracts\OrderStockCoordinatorInterface;
use App\Services\Contracts\RedisStockServiceInterface;
use App\Services\Contracts\RoleServiceInterface;
use App\Services\Contracts\TicketCacheServiceInterface;
use App\Services\Contracts\TicketServiceInterface;
use App\Services\OrderService;
use App\Services\OrderStockCoordinator;
use App\Services\Redis\RedisStockService;
use App\Services\Redis\TicketCacheService;
use App\Services\TicketService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Studio\Totem\Totem;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Repository Bindings
        $this->app->bind(TicketRepositoryInterface::class, EloquentTicketRepository::class);
        $this->app->bind(OrderRepositoryInterface::class, EloquentOrderRepository::class);
        $this->app->bind(AdminRepositoryInterface::class, EloquentAdminRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, EloquentPermissionRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, EloquentRoleRepository::class);
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, EloquentPaymentRepository::class);

        // Service Bindings
        $this->app->bind(TicketServiceInterface::class, TicketService::class);
        $this->app->bind(OrderServiceInterface::class, OrderService::class);
        $this->app->bind(AuthServiceInterface::class, AuthService::class);
        $this->app->bind(BackofficeAuthServiceInterface::class, BackofficeAuthService::class);
        $this->app->bind(RoleServiceInterface::class, RoleService::class);
        $this->app->bind(AdminServiceInterface::class, AdminService::class);
        $this->app->bind(BackofficeUserServiceInterface::class, BackofficeUserService::class);
        $this->app->bind(BackofficeTicketServiceInterface::class, BackofficeTicketService::class);
        $this->app->bind(BackofficeOrderServiceInterface::class, BackofficeOrderService::class);
        $this->app->bind(BackofficePaymentServiceInterface::class, BackofficePaymentService::class);
        $this->app->bind(DashboardServiceInterface::class, DashboardService::class);
        $this->app->bind(RedisStockServiceInterface::class, RedisStockService::class);
        $this->app->bind(TicketCacheServiceInterface::class, TicketCacheService::class);
        $this->app->bind(OrderStockCoordinatorInterface::class, OrderStockCoordinator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Chặn tuyệt đối lỗi N+1 (Lazy Loading) trên môi trường dev/testing
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configureBackofficeAuthorization();
        $this->configureRateLimiting();
    }

    /**
     * Grant full permissions to active Super Admin accounts on the admin guard.
     */
    private function configureBackofficeAuthorization(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof Admin && $user->hasRole(Admin::ROLE_SUPER_ADMIN)) {
                return true;
            }

            return null;
        });

        if (class_exists(Totem::class)) {
            Totem::auth(function ($request): bool {
                $admin = auth(Admin::GUARD_NAME)->user();

                return $admin instanceof Admin
                    && $admin->is_active
                    && $admin->isSuperAdmin();
            });
        }
    }

    /**
     * Configure named rate limiters for anti-spam & brute-force protection.
     */
    private function configureRateLimiting(): void
    {
        // Giới hạn mặc định cho toàn bộ API: 60 req/phút theo user_id hoặc IP
        RateLimiter::for('api', function (Request $request): Limit {
            $identifier = data_get($request->user(), 'id') ?: $request->ip();

            return Limit::perMinute(60)->by("api:{$identifier}");
        });

        // Chống brute-force & spam đăng ký/đăng nhập: 5 req/phút theo email+IP (hoặc IP)
        RateLimiter::for('auth', function (Request $request): array {
            $ip = (string) $request->ip();
            $email = strtolower(trim((string) $request->input('email', '')));

            if (! blank($email)) {
                return [
                    Limit::perMinute(5)->by("auth:{$email}|{$ip}"),
                    Limit::perMinute(15)->by("auth-ip:{$ip}"),
                ];
            }

            return [
                Limit::perMinute(5)->by("auth-ip:{$ip}"),
            ];
        });

        // Giới hạn riêng cho API tra cứu vé public (chống bot cào dữ liệu): 120 req/phút
        RateLimiter::for('tickets-read', function (Request $request): Limit {
            $identifier = data_get($request->user(), 'id') ?: $request->ip();

            return Limit::perMinute(120)->by("tickets:{$identifier}");
        });

        // Chống spam đặt vé (POST /api/v1/orders): tối đa 10 lần đặt vé/phút trên mỗi user
        RateLimiter::for('booking', function (Request $request): Limit {
            $identifier = data_get($request->user(), 'id') ?: $request->ip();

            return Limit::perMinute(10)->by("booking:{$identifier}");
        });

        // Chống brute-force đăng nhập Backoffice: 5 req/phút theo email+IP
        RateLimiter::for('backoffice-auth', function (Request $request): array {
            $ip = (string) $request->ip();
            $email = strtolower(trim((string) $request->input('email', '')));

            if (! blank($email)) {
                return [
                    Limit::perMinute(5)->by("backoffice-auth:{$email}|{$ip}"),
                    Limit::perMinute(15)->by("backoffice-auth-ip:{$ip}"),
                ];
            }

            return [
                Limit::perMinute(5)->by("backoffice-auth-ip:{$ip}"),
            ];
        });

        // Giới hạn cho toàn bộ API Backoffice: 120 req/phút theo admin_id hoặc IP
        RateLimiter::for('backoffice-api', function (Request $request): Limit {
            $identifier = data_get($request->user(), 'id') ?: $request->ip();

            return Limit::perMinute(120)->by("backoffice-api:{$identifier}");
        });
    }
}
