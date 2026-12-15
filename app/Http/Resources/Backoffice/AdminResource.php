<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use App\Models\Admin;
use App\Support\BackofficePermissionCatalog;
use Illuminate\Http\Request;

/**
 * @mixin Admin
 */
class AdminResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSuperAdmin = $this->isSuperAdmin();

        $permissions = $isSuperAdmin
            ? BackofficePermissionCatalog::names()
            : $this->getAllPermissions()->pluck('name')->values()->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => (bool) $this->is_active,
            'is_super_admin' => $isSuperAdmin,
            'roles' => $this->roles->pluck('name')->values()->all(),
            'permissions' => $permissions,
            'last_login_at' => $this->formatDateTime($this->last_login_at),
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
