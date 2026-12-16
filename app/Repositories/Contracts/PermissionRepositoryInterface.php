<?php

namespace App\Repositories\Contracts;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

interface PermissionRepositoryInterface
{
    /**
     * Return all permissions for the given guard ordered by module & sort_order.
     *
     * @return Collection<int, Permission>
     */
    public function allForGuard(string $guardName = 'admin'): Collection;

    /**
     * Return all valid permission names for the given guard.
     *
     * @return array<int, string>
     */
    public function namesForGuard(string $guardName = 'admin'): array;
}
