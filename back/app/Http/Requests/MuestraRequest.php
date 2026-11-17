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
            'tipo' => 'required|string|in:individual,rango',
            'periodicidad_meses' => 'nullable|integer|in:1,4',
            'padron_ids' => 'required_if:tipo,individual|prohibited_if:tipo,rango|array|min:1|max:1000',
            'padron_ids.*' => 'integer|distinct',
            'desde' => 'required_if:tipo,rango|prohibited_if:tipo,individual|date_format:Y-m-d',
            'hasta' => 'required_if:tipo,rango|prohibited_if:tipo,individual|date_format:Y-m-d|after_or_equal:desde',
        ];
    }
}
