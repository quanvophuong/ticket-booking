<?php

namespace App\Http\Requests\Backoffice\Ticket;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTicketsRequest extends FormRequest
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
            'draw' => ['nullable', 'integer', 'min:1'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable'],
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Ticket::STATUS_DRAFT,
                    Ticket::STATUS_PUBLISHED,
                    Ticket::STATUS_SOLD_OUT,
                    Ticket::STATUS_CANCELLED,
                ]),
            ],
            'sale_from' => ['nullable', 'date'],
            'sale_to' => ['nullable', 'date'],
            'date_range' => ['nullable', 'string', 'max:50'],
            'sort_by' => ['nullable', 'string', 'max:50'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
        ];
    }
}
