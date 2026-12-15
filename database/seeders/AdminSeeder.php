<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        $superAdmin = Admin::query()->updateOrCreate(
            ['email' => 'superadmin@ticketbooking.test'],
            [
                'name' => 'Super Administrator',
                'password' => $password,
                'is_active' => true,
            ],
        );
        $superAdmin->syncRoles([Admin::ROLE_SUPER_ADMIN]);

        $operatorAdmin = Admin::query()->updateOrCreate(
            ['email' => 'admin@ticketbooking.test'],
            [
                'name' => 'Operations Admin',
                'password' => $password,
                'is_active' => true,
            ],
        );
        $operatorAdmin->syncRoles([Admin::ROLE_ADMIN]);
    }
}
