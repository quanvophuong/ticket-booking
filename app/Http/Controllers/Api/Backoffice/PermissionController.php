<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Resources\Backoffice\PermissionTreeResource;
use App\Services\Contracts\RoleServiceInterface;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PermissionController extends Controller
{
    public function __construct(
        private readonly RoleServiceInterface $roleService,
    ) {}

    public function tree(): AnonymousResourceCollection
    {
        $tree = $this->roleService->getPermissionTree();

        return PermissionTreeResource::collection(collect($tree));
    }
}
