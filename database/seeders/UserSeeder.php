<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public const TOTAL_USERS = 5_000;
    public const CHUNK_SIZE = 2_000;

    public function run(): void
    {
        DB::disableQueryLog();

        $now = now()->format('Y-m-d H:i:s');
        $hashedPassword = Hash::make('password');

        // Tạo sẵn tài khoản Admin và Customer mặc định để test Auth / RBAC
        DB::table('users')->insertOrIgnore([
            [
                'name' => 'System Admin',
                'email' => 'admin@ticketbooking.test',
                'role' => User::ROLE_ADMIN,
                'email_verified_at' => $now,
                'password' => $hashedPassword,
                'remember_token' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Demo Customer',
                'email' => 'customer@ticketbooking.test',
                'role' => User::ROLE_CUSTOMER,
                'email_verified_at' => $now,
                'password' => $hashedPassword,
                'remember_token' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $existingCount = DB::table('users')->count();
        $remaining = self::TOTAL_USERS - $existingCount;

        if ($remaining <= 0) {
            $this->command?->info("Users table already has {$existingCount} records. Skipping.");
            return;
        }

        $startIndex = (int) DB::table('users')->max('id') + 1;
        $endIndex = $startIndex + $remaining - 1;
        $chunk = [];

        for ($i = $startIndex; $i <= $endIndex; $i++) {
            $chunk[] = [
                'name' => "Customer {$i}",
                'email' => "customer_{$i}@ticketbooking.test",
                'role' => $i % 250 === 0 ? User::ROLE_ADMIN : User::ROLE_CUSTOMER,
                'email_verified_at' => $now,
                'password' => $hashedPassword,
                'remember_token' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($chunk) >= self::CHUNK_SIZE) {
                DB::table('users')->insert($chunk);
                $chunk = [];
            }
        }

        if (! empty($chunk)) {
            DB::table('users')->insert($chunk);
        }

        $this->command?->info("Seeded {$remaining} users (total: " . DB::table('users')->count() . ').');
    }
}
