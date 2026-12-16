<?php

namespace App\Http\Requests\Backoffice\Payment;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'payment_method' => ['required', 'string', 'max:50'],
            'transaction_ref' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'status' => [
                'required',
                'string',
                Rule::in([
                    Payment::STATUS_PENDING,
                    Payment::STATUS_COMPLETED,
                    Payment::STATUS_FAILED,
                    Payment::STATUS_REFUNDED,
                ]),
            ],
            'paid_at' => ['nullable', 'date'],
        ];
    }
}
