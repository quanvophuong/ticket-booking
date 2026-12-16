<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
class RoleResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $permissions = $this->relationLoaded('permissions')
            ? $this->permissions->pluck('name')->values()->all()
            : [];

        $permissionsCount = data_get($this->resource, 'permissions_count');
        $adminsCount = data_get($this->resource, 'users_count');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guard_name,
            'description' => data_get($this->resource, 'description'),
            'is_system' => (bool) data_get($this->resource, 'is_system', false),
            'permissions_count' => ! blank($permissionsCount) ? (int) $permissionsCount : count($permissions),
            'admins_count' => ! blank($adminsCount) ? (int) $adminsCount : 0,
            'permissions' => $permissions,
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
