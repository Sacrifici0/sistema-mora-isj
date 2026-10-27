<?php

namespace App\Http\Requests;

use App\Models\Sincronizacion;
use Illuminate\Foundation\Http\FormRequest;

class SincronizacionIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => 'nullable|string|in:'.implode(',', [
                Sincronizacion::EN_CURSO, Sincronizacion::OK, Sincronizacion::PARCIAL,
                Sincronizacion::ERROR, Sincronizacion::INTERRUMPIDA,
            ]),
            'origen' => 'nullable|string|max:60',
            'tipo' => 'nullable|string|in:'.Sincronizacion::PRUEBA.','.Sincronizacion::COMPLETA,
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
