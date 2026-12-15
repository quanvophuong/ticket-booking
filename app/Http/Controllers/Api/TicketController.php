<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\ListTicketsRequest;
use App\Http\Requests\Ticket\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use App\Services\Contracts\TicketServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketServiceInterface $ticketService,
    ) {}

    public function index(ListTicketsRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $perPage = (int) data_get($validated, 'per_page', 15);

        $paginator = $this->ticketService->listTickets(
            filters: [
                'status' => data_get($validated, 'status'),
                'on_sale' => $request->boolean('on_sale'),
            ],
            perPage: $perPage,
        );

        return TicketResource::collection($paginator);
    }

    public function show(int $ticket): TicketResource
    {
        $model = $this->ticketService->getTicketById($ticket);

        return new TicketResource($model);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = $this->ticketService->createTicket($request->validated());

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }
}
