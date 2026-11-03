<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SegmentosTipoAccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'configuraciones' => 'present|array|max:50',
            'configuraciones.*.rango_mora_id' => [
                'required', 'integer',
                Rule::in(app(\App\Services\Acciones\TipoAccionService::class)->rangosEditables()),
            ],
            'configuraciones.*.canal_id' => [
                'nullable', 'integer',
                Rule::exists('canales', 'id')->where('activo', true),
            ],
        ];
    }

    /** Cada par segmento y canal puede aparecer una sola vez. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $pares = collect($this->input('configuraciones', []))
                    ->map(fn ($fila) => ($fila['rango_mora_id'] ?? '').'|'.($fila['canal_id'] ?? ''));

                if ($pares->count() !== $pares->unique()->count()) {
                    $validator->errors()->add('configuraciones', 'Hay segmentos repetidos con el mismo canal.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'configuraciones' => 'segmentos',
            'configuraciones.*.rango_mora_id' => 'segmento',
            'configuraciones.*.canal_id' => 'canal',
        ];
    }
}
