<?php

namespace App\Services\Backoffice;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contracts\DashboardServiceInterface;
use Illuminate\Support\Facades\Cache;

class DashboardService implements DashboardServiceInterface
{
    private const SUMMARY_CACHE_KEY = 'backoffice:dashboard:summary';

    private const SUMMARY_CACHE_TTL_SECONDS = 30;

    public function getSummary(): array
    {
        return Cache::remember(
            self::SUMMARY_CACHE_KEY,
            self::SUMMARY_CACHE_TTL_SECONDS,
            function (): array {
                $todayStart = now()->startOfDay();

                $ticketCounts = Ticket::query()
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as published', [Ticket::STATUS_PUBLISHED])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as sold_out', [Ticket::STATUS_SOLD_OUT])
                    ->selectRaw('COALESCE(SUM(available_stock), 0) as total_available_stock')
                    ->first();

                $orderCounts = Order::query()
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [Order::STATUS_PENDING])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid', [Order::STATUS_PAID])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled', [Order::STATUS_CANCELLED])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as expired', [Order::STATUS_EXPIRED])
                    ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as today_orders', [$todayStart])
                    ->first();

                $paymentCounts = Payment::query()
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed', [Payment::STATUS_COMPLETED])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [Payment::STATUS_PENDING])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed', [Payment::STATUS_FAILED])
                    ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as refunded', [Payment::STATUS_REFUNDED])
                    ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as total_revenue', [Payment::STATUS_COMPLETED])
                    ->first();

                $totalCustomers = User::query()
                    ->where('role', User::ROLE_CUSTOMER)
                    ->count();

                $recentOrders = Order::query()
                    ->with('user')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(static function (Order $order): array {
                        return [
                            'id' => $order->id,
                            'user_id' => $order->user_id,
                            'user_name' => (string) data_get($order, 'user.name', 'N/A'),
                            'user_email' => (string) data_get($order, 'user.email', ''),
                            'total_amount' => (float) $order->total_amount,
                            'status' => $order->status,
                            'created_at' => $order->created_at?->toIso8601String(),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'tickets' => [
                        'total' => (int) data_get($ticketCounts, 'total', 0),
                        'published' => (int) data_get($ticketCounts, 'published', 0),
                        'sold_out' => (int) data_get($ticketCounts, 'sold_out', 0),
                        'total_available_stock' => (int) data_get($ticketCounts, 'total_available_stock', 0),
                    ],
                    'orders' => [
                        'total' => (int) data_get($orderCounts, 'total', 0),
                        'pending' => (int) data_get($orderCounts, 'pending', 0),
                        'paid' => (int) data_get($orderCounts, 'paid', 0),
                        'cancelled' => (int) data_get($orderCounts, 'cancelled', 0),
                        'expired' => (int) data_get($orderCounts, 'expired', 0),
                        'today_orders' => (int) data_get($orderCounts, 'today_orders', 0),
                    ],
                    'payments' => [
                        'total' => (int) data_get($paymentCounts, 'total', 0),
                        'completed' => (int) data_get($paymentCounts, 'completed', 0),
                        'pending' => (int) data_get($paymentCounts, 'pending', 0),
                        'failed' => (int) data_get($paymentCounts, 'failed', 0),
                        'refunded' => (int) data_get($paymentCounts, 'refunded', 0),
                        'total_revenue' => (float) data_get($paymentCounts, 'total_revenue', 0),
                    ],
                    'users' => [
                        'total_customers' => $totalCustomers,
                    ],
                    'recent_orders' => $recentOrders,
                ];
            }
        );
    }
}
