<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database (170k+ records via chunk insert).
     */
    public function run(): void
    {
        $startedAt = microtime(true);

        $this->call([
            UserSeeder::class,
            TicketSeeder::class,
            OrderSeeder::class,
            BackofficePermissionSeeder::class,
            AdminSeeder::class,
        ]);

        $elapsed = round(microtime(true) - $startedAt, 2);
        $this->command?->info("Database seeding completed in {$elapsed}s.");
    }
}
