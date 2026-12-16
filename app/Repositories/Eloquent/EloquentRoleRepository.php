<?php

namespace App\Repositories\Eloquent;

use App\Models\Admin;
use App\Repositories\Contracts\RoleRepositoryInterface;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

class EloquentRoleRepository implements RoleRepositoryInterface
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE_COLUMNS = [
        'id' => 'id',
        'name' => 'name',
        'permissions_count' => 'permissions_count',
        'users_count' => 'users_count',
        'created_at' => 'created_at',
    ];

    public function paginateForDataTable(array $params): array
    {
        $guardName = Admin::GUARD_NAME;
        $baseQuery = Role::query()->where('guard_name', $guardName);
        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = (clone $baseQuery)
            ->with(['permissions'])
            ->withCount(['permissions', 'users']);

        $search = (string) data_get($params, 'search', '');
        if (! blank($search)) {
            $filteredQuery->where(function ($subQuery) use ($search): void {
                $subQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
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

    public function allForGuard(string $guardName = Admin::GUARD_NAME): Collection
    {
        return Role::query()
            ->where('guard_name', $guardName)
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
    }

    public function findByIdForGuard(int $id, string $guardName = Admin::GUARD_NAME): ?Role
    {
        return Role::query()
            ->with(['permissions'])
            ->withCount(['permissions', 'users'])
            ->where('guard_name', $guardName)
            ->find($id);
    }

    public function create(array $data): Role
    {
        return Role::query()->create($data);
    }

    public function update(Role $role, array $data): Role
    {
        $role->update($data);

        return $role->refresh()->loadMissing(['permissions'])->loadCount(['permissions', 'users']);
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    public function syncPermissions(Role $role, array $permissionNames): Role
    {
        $role->syncPermissions($permissionNames);

        return $role->refresh()->loadMissing(['permissions'])->loadCount(['permissions', 'users']);
    }
}
