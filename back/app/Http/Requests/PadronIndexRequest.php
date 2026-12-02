<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PadronIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'contribuyente_id' => 'nullable|integer|exists:contribuyentes,id',
            'con_gestion' => 'nullable|boolean',
            'pad_tipo' => 'nullable|string|max:40',
            'estado' => 'nullable|string|max:40',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
