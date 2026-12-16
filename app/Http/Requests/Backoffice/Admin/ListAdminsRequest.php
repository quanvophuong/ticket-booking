<?php

namespace App\Http\Requests\Backoffice\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ListAdminsRequest extends FormRequest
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
            'is_active' => ['nullable', 'boolean'],
            'role' => ['nullable', 'string', 'max:100'],
            'sort_by' => ['nullable', 'string', 'max:50'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
        ];
    }
}
