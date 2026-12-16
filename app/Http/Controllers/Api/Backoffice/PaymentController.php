<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Payment\ListPaymentsRequest;
use App\Http\Requests\Backoffice\Payment\StorePaymentRequest;
use App\Http\Requests\Backoffice\Payment\UpdatePaymentRequest;
use App\Http\Resources\Backoffice\BackofficePaymentResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\BackofficePaymentServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;

class PaymentController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'order_id',
        2 => 'payment_method',
        4 => 'amount',
        5 => 'status',
        6 => 'paid_at',
        7 => 'created_at',
    ];

    public function __construct(
        private readonly BackofficePaymentServiceInterface $paymentService,
    ) {}

    public function index(ListPaymentsRequest $request): JsonResponse
    {
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $params['status'] = $request->input('status');
        $params['payment_method'] = $request->input('payment_method');
        $params['order_id'] = $request->input('order_id');
        $params['created_from'] = $request->input('created_from');
        $params['created_to'] = $request->input('created_to');
        $params['date_range'] = $request->input('date_range');

        $result = $this->paymentService->listPaymentsForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = BackofficePaymentResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function show(int $payment): BackofficePaymentResource
    {
        return new BackofficePaymentResource($this->paymentService->getPaymentById($payment));
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $payment = $this->paymentService->createPayment($request->validated());

        return (new BackofficePaymentResource($payment))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdatePaymentRequest $request, int $payment): BackofficePaymentResource
    {
        $updated = $this->paymentService->updatePayment($payment, $request->validated());

        return new BackofficePaymentResource($updated);
    }

    public function destroy(int $payment): JsonResponse
    {
        $this->paymentService->deletePayment($payment);

        return BaseApiResource::messageResponse('Payment deleted successfully.');
    }
}
