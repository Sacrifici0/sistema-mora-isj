<?php

namespace App\Http\Requests;

use App\Services\Cartera\ClasificacionDeudor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CarteraIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'seccion' => 'nullable|in:activas,pagadas',
            'q' => 'nullable|string|max:120',
            'clasificacion_deudor' => ['nullable', Rule::in(array_column(ClasificacionDeudor::catalogo(), 'codigo'))],
            'tributo_id' => 'nullable|integer|exists:tributos,id',
            'fuente_id' => 'nullable|integer|exists:fuentes,id',
            'rango_mora_id' => 'nullable|integer|exists:rangos_mora,id',
            'segmento_nivel' => 'nullable|integer|in:1,2,3',
            'estado' => 'nullable|string|max:40',
            'importe_min' => 'nullable|numeric|min:0',
            'con_contacto' => 'nullable|boolean',
            'con_gestion' => 'nullable|boolean',
            'con_convenio' => 'nullable|boolean',
            'sin_vincular' => 'nullable|boolean',
            'sin_clasificar' => 'nullable|boolean',
            'revision_pendientes' => 'nullable|in:abierta,reaparecida',
            'convenio_informado' => 'nullable|in:SI,NO',
            'orden' => 'nullable|string|in:mora,importe,contribuyente',
            'direccion' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
