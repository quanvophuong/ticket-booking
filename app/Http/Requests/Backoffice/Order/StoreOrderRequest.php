<?php

namespace App\Http\Requests\Backoffice\Order;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Order::STATUS_PENDING,
                    Order::STATUS_PAID,
                ]),
            ],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'idempotency_key' => ['nullable', 'string', 'max:100', 'unique:orders,idempotency_key'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.ticket_id' => ['required', 'integer', 'exists:tickets,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }
}
