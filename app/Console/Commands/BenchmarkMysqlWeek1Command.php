<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BenchmarkMysqlWeek1Command extends Command
{
    protected $signature = 'db:benchmark-week1';

    protected $description = 'Run MySQL 8.4 EXPLAIN ANALYZE, Cursor vs Offset Pagination, and N+1 vs Eager Loading benchmarks';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->error('This benchmark command requires a MySQL connection (current: '.DB::getDriverName().').');

            return self::FAILURE;
        }

        $this->info('=== WEEK 1 MYSQL 8.4 OPTIMIZATION BENCHMARK ===');
        $this->line('Dataset counts:');
        $this->line(sprintf(
            '  users=%d | tickets=%d | orders=%d | order_items=%d | payments=%d',
            DB::table('users')->count(),
            DB::table('tickets')->count(),
            DB::table('orders')->count(),
            DB::table('order_items')->count(),
            DB::table('payments')->count(),
        ));
        $this->newLine();

        $this->benchmarkTicketsCompositeIndex();
        $this->benchmarkOrdersCompositeIndex();
        $this->benchmarkOffsetVsCursorPagination();
        $this->benchmarkNPlusOneVsEagerLoading();

        return self::SUCCESS;
    }

    private function benchmarkTicketsCompositeIndex(): void
    {
        $this->info('1. TICKETS COMPOSITE INDEX: idx_tickets_status_sale_start_id (status, sale_start_at, id)');
        $now = now()->format('Y-m-d H:i:s');

        $sqlWithoutIndex = <<<SQL
            EXPLAIN ANALYZE
            SELECT id, title, price, available_stock, sale_start_at, status
            FROM tickets IGNORE INDEX (idx_tickets_status_sale_start_id)
            WHERE status = 'published'
              AND sale_start_at <= '{$now}'
            ORDER BY sale_start_at ASC, id ASC
            LIMIT 15
        SQL;

        $sqlWithIndex = <<<SQL
            EXPLAIN ANALYZE
            SELECT id, title, price, available_stock, sale_start_at, status
            FROM tickets
            WHERE status = 'published'
              AND sale_start_at <= '{$now}'
            ORDER BY sale_start_at ASC, id ASC
            LIMIT 15
        SQL;

        $this->line('--- [BEFORE] Without Composite Index (IGNORE INDEX) ---');
        $this->printExplain($sqlWithoutIndex);

        $this->line('--- [AFTER] With Composite Index (idx_tickets_status_sale_start_id) ---');
        $this->printExplain($sqlWithIndex);
        $this->newLine();
    }

    private function benchmarkOrdersCompositeIndex(): void
    {
        $this->info('2. ORDERS COMPOSITE INDEX: idx_orders_user_status_created (user_id, status, created_at)');
        $sampleUserId = (int) DB::table('orders')
            ->select('user_id')
            ->where('status', 'paid')
            ->value('user_id');

        $sqlWithoutIndexes = <<<SQL
            EXPLAIN ANALYZE
            SELECT id, user_id, total_amount, status, created_at
            FROM orders IGNORE INDEX (idx_orders_user_status_created)
            WHERE user_id = {$sampleUserId}
              AND status = 'paid'
            ORDER BY created_at DESC, id DESC
            LIMIT 15
        SQL;

        $sqlWithCompositeIndex = <<<SQL
            EXPLAIN ANALYZE
            SELECT id, user_id, total_amount, status, created_at
            FROM orders
            WHERE user_id = {$sampleUserId}
              AND status = 'paid'
            ORDER BY created_at DESC, id DESC
            LIMIT 15
        SQL;

        $this->line("--- [BEFORE] Without Index (Full Table Scan on 50,000 orders, user_id={$sampleUserId}) ---");
        $this->printExplain($sqlWithoutIndexes);

        $this->line('--- [AFTER] With Composite Index (idx_orders_user_status_created) ---');
        $this->printExplain($sqlWithCompositeIndex);
        $this->newLine();
    }

    private function benchmarkOffsetVsCursorPagination(): void
    {
        $this->info('3. DEEP PAGINATION: OFFSET (Page 1,000 / Offset 15,000) vs CURSOR KEYSET PAGINATION');

        $pivot = DB::table('tickets')
            ->select('id', 'sale_start_at')
            ->where('status', 'published')
            ->orderBy('sale_start_at', 'asc')
            ->orderBy('id', 'asc')
            ->offset(14999)
            ->limit(1)
            ->first();

        if (empty($pivot)) {
            $this->warn('Not enough published tickets to test offset 15,000.');

            return;
        }

        $sqlOffset = <<<'SQL'
            EXPLAIN ANALYZE
            SELECT id, title, price, available_stock, sale_start_at, status
            FROM tickets
            WHERE status = 'published'
            ORDER BY sale_start_at ASC, id ASC
            LIMIT 15 OFFSET 15000
        SQL;

        $sqlCursor = <<<SQL
            EXPLAIN ANALYZE
            SELECT id, title, price, available_stock, sale_start_at, status
            FROM tickets
            WHERE status = 'published'
              AND (
                sale_start_at > '{$pivot->sale_start_at}'
                OR (sale_start_at = '{$pivot->sale_start_at}' AND id > {$pivot->id})
              )
            ORDER BY sale_start_at ASC, id ASC
            LIMIT 15
        SQL;

        $this->line('--- [OFFSET PAGINATION] LIMIT 15 OFFSET 15000 ---');
        $this->printExplain($sqlOffset);

        $this->line("--- [CURSOR PAGINATION] Keyset after (sale_start_at='{$pivot->sale_start_at}', id={$pivot->id}) ---");
        $this->printExplain($sqlCursor);
        $this->newLine();
    }

    private function benchmarkNPlusOneVsEagerLoading(): void
    {
        $this->info('4. N+1 LAZY LOADING vs EAGER LOADING (50 Orders -> items.ticket + payments)');

        $previousLazySetting = Model::preventsLazyLoading();

        try {
            Model::preventLazyLoading(false);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $lazyStart = microtime(true);

            $lazyOrders = Order::query()->limit(50)->get();
            foreach ($lazyOrders as $order) {
                foreach ($order->items as $item) {
                    $_ = $item->ticket?->title;
                }
                $_ = $order->payments->count();
            }

            $lazyMs = round((microtime(true) - $lazyStart) * 1000, 2);
            $lazyQueryCount = count(DB::getQueryLog());

            DB::flushQueryLog();
            $eagerStart = microtime(true);

            $eagerOrders = Order::query()
                ->with(['items.ticket', 'payments'])
                ->limit(50)
                ->get();
            foreach ($eagerOrders as $order) {
                foreach ($order->items as $item) {
                    $_ = $item->ticket?->title;
                }
                $_ = $order->payments->count();
            }

            $eagerMs = round((microtime(true) - $eagerStart) * 1000, 2);
            $eagerQueryCount = count(DB::getQueryLog());

            DB::disableQueryLog();

            $this->line(sprintf(
                '  [BEFORE] Lazy Loading (N+1) : %3d SQL queries | %6.2f ms',
                $lazyQueryCount,
                $lazyMs,
            ));
            $this->line(sprintf(
                '  [AFTER]  Eager Loading      : %3d SQL queries | %6.2f ms',
                $eagerQueryCount,
                $eagerMs,
            ));
        } finally {
            Model::preventLazyLoading($previousLazySetting);
        }
    }

    private function printExplain(string $sql): void
    {
        $rows = DB::select($sql);
        foreach ($rows as $row) {
            $values = array_values((array) $row);
            $this->line(trim((string) data_get($values, 0, '')));
        }
    }
}
