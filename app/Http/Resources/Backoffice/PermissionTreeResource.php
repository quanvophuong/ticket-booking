<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class PermissionTreeResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'module' => (string) data_get($this->resource, 'module', ''),
            'label' => (string) data_get($this->resource, 'label', ''),
            'permissions' => (array) data_get($this->resource, 'permissions', []),
        ];
    }
}
