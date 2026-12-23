<?php

namespace App\Console\Commands;

use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contracts\RedisStockServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BenchmarkWeek2ConcurrencyCommand extends Command
{
    protected $signature = 'benchmark:week2-concurrency
                            {--ccu=200 : Number of concurrent booking requests}
                            {--stock=50 : Initial ticket stock}
                            {--url=https://nginx/api/v1/orders : Target booking endpoint inside Docker}';

    protected $description = 'Run a real 200 CCU concurrent HTTP booking benchmark against Nginx/PHP-FPM + Redis Lua';

    public function handle(RedisStockServiceInterface $redisStockService): int
    {
        $ccu = max(1, (int) $this->option('ccu'));
        $stock = max(1, (int) $this->option('stock'));
        $url = (string) $this->option('url');

        $this->info("Preparing {$ccu} CCU benchmark (stock={$stock}) against {$url}...");

        $ticket = Ticket::query()->create([
            'title' => 'Benchmark 200 CCU Event '.Str::random(6),
            'description' => 'Automated Week 2 concurrency stress test',
            'venue' => 'Benchmark Arena',
            'event_date' => now()->addDays(10),
            'price' => 250000,
            'total_stock' => $stock,
            'available_stock' => $stock,
            'sale_start_at' => now()->subMinute(),
            'sale_end_at' => now()->addDays(5),
            'status' => Ticket::STATUS_PUBLISHED,
        ]);

        $redisStockService->syncTicketStock($ticket->id, $stock);

        $users = [];
        $tokens = [];
        $hashedPassword = Hash::make('Password123!');
        for ($i = 0; $i < $ccu; $i++) {
            $user = User::query()->create([
                'name' => "Bench User {$i}",
                'email' => 'bench-'.Str::random(10).'@example.com',
                'password' => $hashedPassword,
                'role' => User::ROLE_CUSTOMER,
            ]);
            $users[] = $user;
            $tokens[] = $user->createToken('bench-token')->plainTextToken;
        }

        $multiHandle = curl_multi_init();
        $handles = [];
        $latencies = [];

        $payload = json_encode([
            'items' => [
                ['ticket_id' => $ticket->id, 'quantity' => 1],
            ],
            'payment_method' => 'vnpay',
        ]);

        for ($i = 0; $i < $ccu; $i++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_HTTPHEADER => [
                    'Host: ticket-booking.dev',
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'Authorization: Bearer '.$tokens[$i],
                    'Idempotency-Key: bench-'.$ticket->id.'-'.$i,
                ],
            ]);
            curl_multi_add_handle($multiHandle, $ch);
            $handles[$i] = $ch;
        }

        $startTime = microtime(true);
        $running = null;
        do {
            $status = curl_multi_exec($multiHandle, $running);
            if ($running) {
                curl_multi_select($multiHandle, 0.05);
            }
        } while ($running > 0 && $status === CURLM_OK);
        $totalElapsedMs = round((microtime(true) - $startTime) * 1000, 2);

        $statusCounts = [];
        foreach ($handles as $ch) {
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $totalTimeMs = round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, 2);
            $latencies[] = $totalTimeMs;
            $statusCounts[$httpCode] = (int) data_get($statusCounts, $httpCode, 0) + 1;

            curl_multi_remove_handle($multiHandle, $ch);
            curl_close($ch);
        }
        curl_multi_close($multiHandle);

        sort($latencies);
        $p50 = $latencies[(int) floor(count($latencies) * 0.50)] ?? 0;
        $p95 = $latencies[(int) floor(count($latencies) * 0.95)] ?? 0;
        $p99 = $latencies[(int) floor(count($latencies) * 0.99)] ?? 0;
        $rps = $totalElapsedMs > 0 ? round(($ccu / ($totalElapsedMs / 1000)), 2) : 0;

        $ticket->refresh();
        $totalSoldQty = (int) OrderItem::query()->where('ticket_id', $ticket->id)->sum('quantity');
        $orderIds = OrderItem::query()->where('ticket_id', $ticket->id)->pluck('order_id')->unique()->all();

        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Concurrency (CCU)', (string) $ccu],
                ['Initial Stock', (string) $stock],
                ['Total Elapsed', "{$totalElapsedMs} ms"],
                ['Throughput', "{$rps} req/s"],
                ['Latency p50 / p95 / p99', "{$p50} ms / {$p95} ms / {$p99} ms"],
                ['HTTP 201 (Created)', (string) data_get($statusCounts, 201, 0)],
                ['HTTP 409 (Conflict / Sold Out)', (string) data_get($statusCounts, 409, 0)],
                ['HTTP 500 (Server Errors)', (string) data_get($statusCounts, 500, 0)],
                ['DB Remaining Stock', (string) $ticket->available_stock],
                ['DB Total Sold Qty', (string) $totalSoldQty],
                ['Overselling Check', $totalSoldQty === $stock && $ticket->available_stock === 0 ? 'PASS (0 oversold)' : 'FAIL'],
            ],
        );

        // Cleanup benchmark records
        DB::transaction(function () use ($orderIds, $ticket, $users): void {
            if (! empty($orderIds)) {
                DB::table('payments')->whereIn('order_id', $orderIds)->delete();
                DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
                DB::table('orders')->whereIn('id', $orderIds)->delete();
            }
            $ticket->delete();
            $userIds = array_map(static fn (User $u): int => $u->id, $users);
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
        });
        $redisStockService->invalidateTicketStock($ticket->id);

        return ($totalSoldQty === $stock && $ticket->available_stock === 0 && (int) data_get($statusCounts, 500, 0) === 0)
            ? self::SUCCESS
            : self::FAILURE;
    }
}
