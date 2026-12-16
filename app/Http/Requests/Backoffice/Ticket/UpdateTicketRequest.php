<?php

namespace App\Http\Requests\Backoffice\Ticket;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'venue' => ['nullable', 'string', 'max:255'],
            'event_date' => ['nullable', 'date'],
            'price' => ['required', 'numeric', 'min:0'],
            'total_stock' => ['required', 'integer', 'min:1'],
            'available_stock' => ['required', 'integer', 'min:0', 'lte:total_stock'],
            'sale_start_at' => ['required', 'date'],
            'sale_end_at' => ['nullable', 'date', 'after:sale_start_at'],
            'status' => [
                'required',
                'string',
                Rule::in([
                    Ticket::STATUS_DRAFT,
                    Ticket::STATUS_PUBLISHED,
                    Ticket::STATUS_SOLD_OUT,
                    Ticket::STATUS_CANCELLED,
                ]),
            ],
        ];
    }
}
