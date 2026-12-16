<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Admin\ListAdminsRequest;
use App\Http\Requests\Backoffice\Admin\StoreAdminRequest;
use App\Http\Requests\Backoffice\Admin\UpdateAdminRequest;
use App\Http\Resources\Backoffice\AdminResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\AdminServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'name',
        2 => 'email',
        4 => 'is_active',
        5 => 'last_login_at',
        6 => 'created_at',
    ];

    public function __construct(
        private readonly AdminServiceInterface $adminService,
    ) {}

    public function index(ListAdminsRequest $request): JsonResponse
    {
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $params['is_active'] = $request->input('is_active');
        $params['role'] = $request->input('role');

        $result = $this->adminService->listAdminsForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = AdminResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function show(int $admin): AdminResource
    {
        return new AdminResource($this->adminService->getAdminById($admin));
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $admin = $this->adminService->createAdmin($request->validated());

        return (new AdminResource($admin))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAdminRequest $request, int $admin): AdminResource
    {
        $updated = $this->adminService->updateAdmin($admin, $request->validated(), $request->user());

        return new AdminResource($updated);
    }

    public function destroy(Request $request, int $admin): JsonResponse
    {
        $this->adminService->deleteAdmin($admin, $request->user());

        return BaseApiResource::messageResponse('Administrator deleted successfully.');
    }
}
