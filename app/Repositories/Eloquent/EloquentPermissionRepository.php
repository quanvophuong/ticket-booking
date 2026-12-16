<?php

namespace App\Repositories\Eloquent;

use App\Models\Admin;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

class EloquentPermissionRepository implements PermissionRepositoryInterface
{
    public function allForGuard(string $guardName = Admin::GUARD_NAME): Collection
    {
        return Permission::query()
            ->where('guard_name', $guardName)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function namesForGuard(string $guardName = Admin::GUARD_NAME): array
    {
        return Permission::query()
            ->where('guard_name', $guardName)
            ->orderBy('sort_order')
            ->pluck('name')
            ->values()
            ->all();
    }
}
