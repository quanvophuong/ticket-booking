<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\User\ListUsersRequest;
use App\Http\Requests\Backoffice\User\StoreUserRequest;
use App\Http\Requests\Backoffice\User\UpdateUserRequest;
use App\Http\Resources\Backoffice\BackofficeUserResource;
use App\Http\Resources\BaseApiResource;
use App\Http\Resources\OrderResource;
use App\Services\Contracts\BackofficeUserServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'name',
        2 => 'email',
        3 => 'role',
        4 => 'email_verified_at',
        5 => 'orders_count',
        6 => 'created_at',
    ];

    public function __construct(
        private readonly BackofficeUserServiceInterface $userService,
    ) {}

    public function index(ListUsersRequest $request): JsonResponse
    {
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $params['role'] = $request->input('role');
        $params['verified'] = $request->input('verified');

        $result = $this->userService->listUsersForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = BackofficeUserResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function show(int $user): BackofficeUserResource
    {
        return new BackofficeUserResource($this->userService->getUserById($user));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userService->createUser($request->validated());

        return (new BackofficeUserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, int $user): BackofficeUserResource
    {
        $updated = $this->userService->updateUser($user, $request->validated());

        return new BackofficeUserResource($updated);
    }

    public function destroy(int $user): JsonResponse
    {
        $this->userService->deleteUser($user);

        return BaseApiResource::messageResponse('User deleted successfully.');
    }

    public function orders(Request $request, int $user): JsonResponse
    {
        $columnMap = [
            0 => 'id',
            2 => 'total_amount',
            4 => 'status',
            5 => 'created_at',
        ];

        $params = DataTableQuery::parse($request->all(), $columnMap, 'created_at', 'desc');
        $params['status'] = $request->input('status');

        $result = $this->userService->listUserOrdersForDataTable($user, $params);
        $items = data_get($result, 'items', collect());
        $data = OrderResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }
}
