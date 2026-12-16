<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @mixin User
 */
class BackofficeUserResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ordersCount = data_get($this->resource, 'orders_count');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_verified' => ! empty($this->email_verified_at),
            'orders_count' => ! blank($ordersCount) ? (int) $ordersCount : 0,
            'email_verified_at' => $this->formatDateTime($this->email_verified_at),
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
