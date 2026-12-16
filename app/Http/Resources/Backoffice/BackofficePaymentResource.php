<?php

namespace App\Http\Resources\Backoffice;

use App\Http\Resources\BaseApiResource;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * @mixin Payment
 */
class BackofficePaymentResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'payment_method' => $this->payment_method,
            'transaction_ref' => $this->transaction_ref,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'paid_at' => $this->formatDateTime($this->paid_at),
            'order' => $this->whenLoaded('order', function (): array {
                return [
                    'id' => $this->order->id,
                    'status' => $this->order->status,
                    'total_amount' => (float) $this->order->total_amount,
                    'user_name' => (string) data_get($this->order, 'user.name', ''),
                    'user_email' => (string) data_get($this->order, 'user.email', ''),
                ];
            }),
            'created_at' => $this->formatDateTime($this->created_at),
            'updated_at' => $this->formatDateTime($this->updated_at),
        ];
    }
}
