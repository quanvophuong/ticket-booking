<?php

namespace App\Repositories\Eloquent;

use App\Models\Admin;
use App\Repositories\Contracts\AdminRepositoryInterface;

class EloquentAdminRepository implements AdminRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'name' => 'name',
        'email' => 'email',
        'is_active' => 'is_active',
        'last_login_at' => 'last_login_at',
        'created_at' => 'created_at',
    ];

    public function paginateForDataTable(array $params): array
    {
        $baseQuery = Admin::query();
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)
            ->with(['roles.permissions', 'permissions']);

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $filteredQuery->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $isActive = data_get($params, 'is_active');
        if (! blank($isActive)) {
            $filteredQuery->where('is_active', filter_var($isActive, FILTER_VALIDATE_BOOLEAN));
        }

        $roleName = (string) data_get($params, 'role', '');
        if (! blank($roleName)) {
            $filteredQuery->whereHas('roles', function ($roleQuery) use ($roleName): void {
                $roleQuery->where('name', $roleName)
                    ->where('guard_name', Admin::GUARD_NAME);
            });
        }

        $recordsFiltered = (clone $filteredQuery)->count();

        $requestedSort = (string) data_get($params, 'sort_by', 'id');
        $sortColumn = (string) data_get(self::SORTABLE_COLUMNS, $requestedSort, 'id');
        $sortDir = strtolower((string) data_get($params, 'sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $start = max(0, (int) data_get($params, 'start', 0));
        $length = max(1, min((int) data_get($params, 'length', 15), 100));

        $items = $filteredQuery
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('id', 'asc')
            ->skip($start)
            ->take($length)
            ->get();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'items' => $items,
        ];
    }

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

    public function create(array $data): Admin
    {
        return Admin::query()->create($data);
    }

    public function update(Admin $admin, array $data): Admin
    {
        $admin->update($data);

        return $admin->refresh()->loadMissing(['roles.permissions', 'permissions']);
    }

    public function delete(Admin $admin): void
    {
        $admin->delete();
    }

    public function syncRoles(Admin $admin, array $roleNames): Admin
    {
        $admin->syncRoles($roleNames);

        return $admin->refresh()->loadMissing(['roles.permissions', 'permissions']);
    }

    public function countOtherActiveSuperAdmins(int $excludeAdminId): int
    {
        return Admin::query()
            ->where('id', '!=', $excludeAdminId)
            ->where('is_active', true)
            ->whereHas('roles', function ($query): void {
                $query->where('name', Admin::ROLE_SUPER_ADMIN)
                    ->where('guard_name', Admin::GUARD_NAME);
            })
            ->count();
    }

    public function touchLastLogin(Admin $admin): Admin
    {
        $admin->update([
            'last_login_at' => now(),
        ]);

        return $admin->refresh()->loadMissing(['roles.permissions', 'permissions']);
    }
}
