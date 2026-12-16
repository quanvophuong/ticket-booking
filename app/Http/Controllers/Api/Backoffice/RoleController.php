<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Role\ListRolesRequest;
use App\Http\Requests\Backoffice\Role\StoreRoleRequest;
use App\Http\Requests\Backoffice\Role\UpdateRoleRequest;
use App\Http\Resources\Backoffice\RoleResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\RoleServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'name',
        3 => 'permissions_count',
        4 => 'users_count',
        5 => 'created_at',
    ];

    public function __construct(
        private readonly RoleServiceInterface $roleService,
    ) {}

    public function index(ListRolesRequest $request): JsonResponse
    {
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $result = $this->roleService->listRolesForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = RoleResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function all(Request $request): JsonResponse
    {
        $roles = $this->roleService->listAllRoles();

        return response()->json([
            'data' => RoleResource::collection($roles)->resolve($request),
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    }

    public function show(int $role): RoleResource
    {
        return new RoleResource($this->roleService->getRoleById($role));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->roleService->createRole($request->validated());

        return (new RoleResource($role))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateRoleRequest $request, int $role): RoleResource
    {
        $updated = $this->roleService->updateRole($role, $request->validated());

        return new RoleResource($updated);
    }

    public function destroy(int $role): JsonResponse
    {
        $this->roleService->deleteRole($role);

        return BaseApiResource::messageResponse('Role deleted successfully.');
    }
}
