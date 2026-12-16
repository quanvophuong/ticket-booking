<?php

namespace App\Http\Requests\Backoffice\Payment;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentRequest extends FormRequest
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
            'payment_method' => ['sometimes', 'string', 'max:50'],
            'transaction_ref' => ['sometimes', 'nullable', 'string', 'max:100'],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'status' => [
                'sometimes',
                'string',
                Rule::in([
                    Payment::STATUS_PENDING,
                    Payment::STATUS_COMPLETED,
                    Payment::STATUS_FAILED,
                    Payment::STATUS_REFUNDED,
                ]),
            ],
            'paid_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
