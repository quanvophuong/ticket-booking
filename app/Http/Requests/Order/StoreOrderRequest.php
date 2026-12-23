<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $headerKey = trim((string) $this->header('Idempotency-Key', ''));
        $bodyKey = trim((string) $this->input('idempotency_key', ''));

        if (! blank($headerKey)) {
            $this->merge(['idempotency_key' => $headerKey]);
        } elseif (! blank($bodyKey)) {
            $this->merge(['idempotency_key' => $bodyKey]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.ticket_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'payment_method' => [
                'required',
                'string',
                Rule::in(['credit_card', 'bank_transfer', 'momo', 'vnpay']),
            ],
        ];
    }
}
