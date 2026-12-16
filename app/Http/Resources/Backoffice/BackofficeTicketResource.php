<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use App\Models\Ticket;
use Illuminate\Http\Request;

/**
 * @mixin Ticket
 */
class BackofficeTicketResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $orderItemsCount = data_get($this->resource, 'order_items_count');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'venue' => $this->venue,
            'event_date' => $this->formatDateTime($this->event_date),
            'price' => (float) $this->price,
            'total_stock' => $this->total_stock,
            'available_stock' => $this->available_stock,
            'sale_start_at' => $this->formatDateTime($this->sale_start_at),
            'sale_end_at' => $this->formatDateTime($this->sale_end_at),
            'status' => $this->status,
            'order_items_count' => ! blank($orderItemsCount) ? (int) $orderItemsCount : 0,
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
