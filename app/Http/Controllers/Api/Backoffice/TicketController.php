<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\Ticket\ListTicketsRequest;
use App\Http\Requests\Backoffice\Ticket\StoreTicketRequest;
use App\Http\Requests\Backoffice\Ticket\UpdateTicketRequest;
use App\Http\Resources\Backoffice\BackofficeTicketResource;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\BackofficeTicketServiceInterface;
use App\Support\DataTableQuery;
use Illuminate\Http\JsonResponse;

class TicketController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DATATABLE_COLUMNS = [
        0 => 'id',
        1 => 'title',
        2 => 'price',
        3 => 'available_stock',
        4 => 'sale_start_at',
        5 => 'status',
        6 => 'created_at',
    ];

    public function __construct(
        private readonly BackofficeTicketServiceInterface $ticketService,
    ) {}

    public function index(ListTicketsRequest $request): JsonResponse
    {
        $params = DataTableQuery::parse($request->all(), self::DATATABLE_COLUMNS, 'id', 'desc');
        $params['status'] = $request->input('status');
        $params['sale_from'] = $request->input('sale_from');
        $params['sale_to'] = $request->input('sale_to');
        $params['date_range'] = $request->input('date_range');

        $result = $this->ticketService->listTicketsForDataTable($params);
        $items = data_get($result, 'items', collect());

        $data = BackofficeTicketResource::collection($items)->resolve($request);

        return response()->json(DataTableQuery::response(
            draw: (int) data_get($params, 'draw', 1),
            recordsTotal: (int) data_get($result, 'recordsTotal', 0),
            recordsFiltered: (int) data_get($result, 'recordsFiltered', 0),
            data: $data,
        ));
    }

    public function show(int $ticket): BackofficeTicketResource
    {
        return new BackofficeTicketResource($this->ticketService->getTicketById($ticket));
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = $this->ticketService->createTicket($request->validated());

        return (new BackofficeTicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTicketRequest $request, int $ticket): BackofficeTicketResource
    {
        $updated = $this->ticketService->updateTicket($ticket, $request->validated());

        return new BackofficeTicketResource($updated);
    }

    public function destroy(int $ticket): JsonResponse
    {
        $this->ticketService->deleteTicket($ticket);

        return BaseApiResource::messageResponse('Ticket deleted successfully.');
    }
}
