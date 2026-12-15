<?php

namespace Database\Seeders;

use App\Models\Ticket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TicketSeeder extends Seeder
{
    public const TOTAL_TICKETS = 30_000;
    public const CHUNK_SIZE = 2_000;

    private const VENUES = [
        'My Dinh National Stadium, Hanoi',
        'Phu Tho Indoor Stadium, Ho Chi Minh City',
        'SECC Exhibition Center, District 7, HCMC',
        'National Convention Center, Hanoi',
        'Ariyana Convention Centre, Da Nang',
        'Hoa Binh Theatre, Ho Chi Minh City',
        'Vietnam National Opera & Ballet, Hanoi',
        'Military Zone 7 Stadium, Ho Chi Minh City',
    ];

    private const CATEGORIES = [
        'Live Concert',
        'Music Festival',
        'Tech Summit',
        'Championship Match',
        'Symphony Night',
        'Stand-up Comedy',
        'Indie Showcase',
        'Esports Arena Finals',
    ];

    private const PRICES = [
        150000.00,
        299000.00,
        499000.00,
        799000.00,
        1200000.00,
        1999000.00,
        3500000.00,
        5000000.00,
    ];

    public function run(): void
    {
        DB::disableQueryLog();

        $existingCount = DB::table('tickets')->count();
        $remaining = self::TOTAL_TICKETS - $existingCount;

        if ($remaining <= 0) {
            $this->command?->info("Tickets table already has {$existingCount} records. Skipping.");
            return;
        }

        $baseTimestamp = now()->getTimestamp();
        $nowFormatted = date('Y-m-d H:i:s', $baseTimestamp);
        $startIndex = (int) DB::table('tickets')->max('id') + 1;
        $endIndex = $startIndex + $remaining - 1;
        $chunk = [];

        $venueCount = count(self::VENUES);
        $categoryCount = count(self::CATEGORIES);
        $priceCount = count(self::PRICES);

        for ($i = $startIndex; $i <= $endIndex; $i++) {
            // Phân bổ trạng thái thực tế để test EXPLAIN ANALYZE trên (status, sale_start_at, id)
            $mod = $i % 20;
            if ($mod < 13) {
                $status = Ticket::STATUS_PUBLISHED; // 65%
            } elseif ($mod < 16) {
                $status = Ticket::STATUS_SOLD_OUT;  // 15%
            } elseif ($mod < 18) {
                $status = Ticket::STATUS_DRAFT;     // 10%
            } else {
                $status = Ticket::STATUS_CANCELLED; // 10%
            }

            $totalStock = 100 + (($i * 37) % 4901); // 100 -> 5000 vé
            $availableStock = match ($status) {
                Ticket::STATUS_SOLD_OUT => 0,
                Ticket::STATUS_DRAFT => $totalStock,
                default => ($i * 19) % ($totalStock + 1),
            };
            if ($status === Ticket::STATUS_PUBLISHED && $availableStock === 0) {
                $availableStock = 25;
            }

            // Trải thời gian mở bán từ -45 ngày đến +45 ngày
            $offsetSeconds = (($i * 7919) % (90 * 86400)) - (45 * 86400);
            $saleStartTs = $baseTimestamp + $offsetSeconds;
            $saleEndTs = $saleStartTs + (14 * 86400);
            $eventTs = $saleEndTs + (7 * 86400);

            $category = self::CATEGORIES[$i % $categoryCount];
            $venue = self::VENUES[$i % $venueCount];
            $price = self::PRICES[$i % $priceCount];

            $chunk[] = [
                'title' => "{$category} #{$i}",
                'description' => "Official admission ticket for {$category} #{$i} hosted at {$venue}.",
                'venue' => $venue,
                'event_date' => date('Y-m-d H:i:s', $eventTs),
                'price' => $price,
                'total_stock' => $totalStock,
                'available_stock' => $availableStock,
                'sale_start_at' => date('Y-m-d H:i:s', $saleStartTs),
                'sale_end_at' => date('Y-m-d H:i:s', $saleEndTs),
                'status' => $status,
                'created_at' => $nowFormatted,
                'updated_at' => $nowFormatted,
            ];

            if (count($chunk) >= self::CHUNK_SIZE) {
                DB::table('tickets')->insert($chunk);
                $chunk = [];
            }
        }

        if (! empty($chunk)) {
            DB::table('tickets')->insert($chunk);
        }

        $this->command?->info("Seeded {$remaining} tickets (total: " . DB::table('tickets')->count() . ').');
    }
}
