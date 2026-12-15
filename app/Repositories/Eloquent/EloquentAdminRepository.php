<?php

namespace App\Repositories\Eloquent;

use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;

class EloquentAdminRepository implements AdminRepositoryInterface
{
    public function findById(int $id): ?Admin
    {
        return Admin::query()
            ->with(['roles.permissions', 'permissions'])
            ->find($id);
    }

    public function findByEmail(string $email): ?Admin
    {
        return Admin::query()
            ->with(['roles.permissions', 'permissions'])
            ->where('email', $email)
            ->first();
    }

    public function touchLastLogin(Admin $admin): Admin
    {
        $admin->update([
            'last_login_at' => now(),
        ]);

        return $admin->refresh()->loadMissing(['roles.permissions', 'permissions']);
    }
}
