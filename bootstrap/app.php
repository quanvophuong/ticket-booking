<?php

use App\Exceptions\ApiProblemException;
use App\Exceptions\ProblemDetailsRenderer;
use App\Http\Middleware\EnsureAdminApiAuthenticated;
use App\Http\Middleware\EnsureAdminAuthenticated;
use App\Http\Middleware\EnsureIdempotencyKey;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')
                ->prefix('backoffice')
                ->name('backoffice.')
                ->group(base_path('routes/backoffice.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToGroup('api', ForceJsonResponse::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'idempotency' => EnsureIdempotencyKey::class,
            'admin.auth' => EnsureAdminAuthenticated::class,
            'admin.api' => EnsureAdminApiAuthenticated::class,
            'permission' => PermissionMiddleware::class,
            'spatie.role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request): ?string {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            if ($request->is('backoffice*') || $request->is('telescope*') || $request->is('totem*')) {
                return '/backoffice/login';
            }

            return '/login';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([
            ApiProblemException::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ProblemDetailsRenderer::render($e, $request);
            }

            return null;
        });
    })->create();
