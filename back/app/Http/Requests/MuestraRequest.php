<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MuestraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => 'required|string|max:120',

            'descripcion' => 'nullable|string|max:1000',

            'tipo' => 'required|string|in:individual,cartera',

            'periodicidad_meses' => 'nullable|integer|in:1,4',

            'padron_ids' => 'required_if:tipo,individual|prohibited_if:tipo,cartera|array|min:1|max:1000',

            'padron_ids.*' => 'integer|distinct',

            'desde' => 'missing',

            'hasta' => 'missing',
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.required' => 'Seleccioná un criterio de selección.',

            'tipo.in' => 'El criterio debe ser selección individual o toda la cartera pendiente.',

            'padron_ids.required_if' => 'Seleccioná al menos un padrón.',

            'padron_ids.prohibited_if' => 'La selección de toda la cartera no admite padrones individuales.',

            'padron_ids.max' => 'Podés seleccionar hasta 1000 padrones individualmente.',

            'padron_ids.*.distinct' => 'No se pueden seleccionar padrones duplicados.',

            'desde.missing' => 'La selección por rango de fechas ya no está disponible.',

            'hasta.missing' => 'La selección por rango de fechas ya no está disponible.',
        ];
    }
}