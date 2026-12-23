<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Order\ListOrdersRequest;
use App\Http\Requests\Backoffice\Order\StoreOrderRequest;
use App\Http\Requests\Backoffice\Order\UpdateOrderRequest;
use App\Http\Resources\Backoffice\BackofficeOrderResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\BackofficeOrderServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'user_id',
        2 => 'total_amount',
        // Index 3 is the computed, non-sortable `items_count` column.
        4 => 'status',
        5 => 'created_at',
    ];

    public function __construct(
        private readonly BackofficeOrderServiceInterface $orderService,
    ) {}

    public function index(ListOrdersRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $params['status'] = data_get($validated, 'status');
        $params['user_id'] = data_get($validated, 'user_id');
        $params['created_from'] = data_get($validated, 'created_from');
        $params['created_to'] = data_get($validated, 'created_to');
        $params['date_range'] = data_get($validated, 'date_range');

        $result = $this->orderService->listOrdersForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = BackofficeOrderResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function show(int $order): BackofficeOrderResource
    {
        return new BackofficeOrderResource($this->orderService->getOrderById($order));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->createOrder($request->validated());

        return (new BackofficeOrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateOrderRequest $request, int $order): BackofficeOrderResource
    {
        $updated = $this->orderService->updateOrder($order, $request->validated());

        return new BackofficeOrderResource($updated);
    }

    public function destroy(int $order): JsonResponse
    {
        $this->orderService->deleteOrder($order);

        return BaseApiResource::messageResponse('Order deleted successfully.');
    }
}
