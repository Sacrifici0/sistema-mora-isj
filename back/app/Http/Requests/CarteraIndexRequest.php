<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CarteraIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => 'nullable|string|max:120',
            'clasificacion_deudor' => ['nullable', \Illuminate\Validation\Rule::in(array_column(\App\Services\Cartera\ClasificacionDeudor::catalogo(), 'codigo'))],
            'tributo_id' => 'nullable|integer|exists:tributos,id',
            'fuente_id' => 'nullable|integer|exists:fuentes,id',
            'rango_mora_id' => 'nullable|integer|exists:rangos_mora,id',
            'estado' => 'nullable|string|max:40',
            'importe_min' => 'nullable|numeric|min:0',
            'con_contacto' => 'nullable|boolean',
            'con_convenio' => 'nullable|boolean',
            'sin_vincular' => 'nullable|boolean',
            'sin_clasificar' => 'nullable|boolean',
            'convenio_informado' => 'nullable|in:SI,NO',
            'orden' => 'nullable|string|in:mora,importe,contribuyente',
            'direccion' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
