<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\ListOrdersRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\Contracts\OrderServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderServiceInterface $orderService,
    ) {}

    public function index(ListOrdersRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $perPage = (int) data_get($validated, 'per_page', 15);

        $paginator = $this->orderService->listUserOrders(
            user: $request->user(),
            filters: [
                'status' => data_get($validated, 'status'),
            ],
            perPage: $perPage,
        );

        return OrderResource::collection($paginator);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $headerKey = trim((string) $request->header('Idempotency-Key', ''));
        $bodyKey = trim((string) data_get($validated, 'idempotency_key', ''));
        $idempotencyKey = ! blank($headerKey)
            ? $headerKey
            : (! blank($bodyKey) ? $bodyKey : null);

        $order = $this->orderService->placeOrder(
            user: $request->user(),
            items: (array) data_get($validated, 'items', []),
            idempotencyKey: $idempotencyKey,
            paymentMethod: (string) data_get($validated, 'payment_method', 'bank_transfer'),
        );

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, int $order): OrderResource
    {
        $model = $this->orderService->getUserOrder($request->user(), $order);

        return new OrderResource($model);
    }
}
