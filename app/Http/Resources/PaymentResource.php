<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * @mixin Payment
 */
class PaymentResource extends BaseApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_method' => $this->payment_method,
            'transaction_ref' => $this->transaction_ref,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'paid_at' => $this->formatDateTime($this->paid_at),
            'created_at' => $this->formatDateTime($this->created_at),
        ];
    }
}
