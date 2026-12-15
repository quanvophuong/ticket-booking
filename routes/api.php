<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Backoffice\AuthController as BackofficeAuthController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware('throttle:api')
    ->group(function (): void {
        // Public & Authenticated Auth Routes
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::middleware('throttle:auth')->group(function (): void {
                Route::post('/register', [AuthController::class, 'register'])->name('register');
                Route::post('/login', [AuthController::class, 'login'])->name('login');
            });

            Route::middleware('auth:sanctum')->group(function (): void {
                Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
                Route::get('/me', [AuthController::class, 'me'])->name('me');
            });
        });

        // Public Ticket Routes (Cursor Pagination + Filter)
        Route::prefix('tickets')
            ->name('tickets.')
            ->withoutMiddleware('throttle:api')
            ->middleware('throttle:tickets-read')
            ->group(function (): void {
                Route::get('/', [TicketController::class, 'index'])->name('index');
                Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
            });

        // Authenticated Booking Routes (Customer & Admin)
        Route::middleware(['auth:sanctum', 'role:customer,admin'])
            ->prefix('orders')
            ->name('orders.')
            ->group(function (): void {
                Route::get('/', [OrderController::class, 'index'])->name('index');
                Route::post('/', [OrderController::class, 'store'])
                    ->middleware('throttle:booking')
                    ->name('store');
                Route::get('/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
            });

        // Admin-only Routes (Legacy Week 1 RBAC - deprecated in favor of /api/v1/backoffice/tickets)
        Route::middleware(['auth:sanctum', 'role:admin'])
            ->prefix('admin')
            ->name('admin.')
            ->group(function (): void {
                Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
            });

        // Dedicated Backoffice API Routes (Isolated Admin Guard + Spatie RBAC)
        Route::prefix('backoffice')
            ->name('backoffice.')
            ->withoutMiddleware('throttle:api')
            ->middleware('throttle:backoffice-api')
            ->group(function (): void {
                Route::prefix('auth')->name('auth.')->group(function (): void {
                    Route::post('/login', [BackofficeAuthController::class, 'login'])
                        ->middleware('throttle:backoffice-auth')
                        ->name('login');

                    Route::middleware('admin.api')->group(function (): void {
                        Route::post('/logout', [BackofficeAuthController::class, 'logout'])->name('logout');
                        Route::get('/me', [BackofficeAuthController::class, 'me'])->name('me');
                    });
                });
            });
    });
