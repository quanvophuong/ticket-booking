<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use App\Http\Resources\OrderItemResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\UserResource;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * @mixin Order
 */
class BackofficeOrderResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'idempotency_key' => $this->idempotency_key,
            'total_amount' => (float) $this->total_amount,
            'status' => $this->status,
            'items_count' => $this->whenLoaded('items', fn (): int => $this->items->count(), 0),
            'user' => new UserResource($this->whenLoaded('user')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
