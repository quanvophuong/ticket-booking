<?php

namespace App\Providers;

use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Repositories\Eloquent\EloquentOrderRepository;
use App\Repositories\Eloquent\EloquentTicketRepository;
use App\Services\AuthService;
use App\Services\Contracts\AuthServiceInterface;
use App\Services\Contracts\OrderServiceInterface;
use App\Services\Contracts\TicketServiceInterface;
use App\Services\OrderService;
use App\Services\TicketService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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

        // Service Bindings
        $this->app->bind(TicketServiceInterface::class, TicketService::class);
        $this->app->bind(OrderServiceInterface::class, OrderService::class);
        $this->app->bind(AuthServiceInterface::class, AuthService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Chặn tuyệt đối lỗi N+1 (Lazy Loading) trên môi trường dev/testing
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configureRateLimiting();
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
    }
}
