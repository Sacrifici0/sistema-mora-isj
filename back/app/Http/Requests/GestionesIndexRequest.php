<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GestionesIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
            'user_id' => 'nullable|integer|exists:users,id',
            'tipo_accion_id' => 'nullable|integer|exists:tipos_accion,id',
            'canal_id' => 'nullable|integer|exists:canales,id',
            'deuda_id' => 'nullable|integer|exists:deudas,id',
            'contribuyente_id' => 'nullable|integer|exists:contribuyentes,id',
            'estado' => 'nullable|string|max:40',
            'direccion' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
