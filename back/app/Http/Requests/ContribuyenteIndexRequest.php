<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContribuyenteIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'estado' => 'nullable|string|in:activo,inactivo',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
