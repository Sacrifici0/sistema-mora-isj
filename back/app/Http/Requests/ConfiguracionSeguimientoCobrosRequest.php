<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfiguracionSeguimientoCobrosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(
            'administrar_seguimiento_cobros'
        ) ?? false;
    }

    public function rules(): array
    {
        $maximo = match ($this->input('unidad')) {
            'dias' => 365,
            'semanas' => 52,
            'meses' => 12,
            default => 0,
        };

        return [
            'cantidad' => [
                'required',
                'integer',
                'min:1',
                'max:' . $maximo,
            ],

            'unidad' => [
                'required',
                Rule::in([
                    'dias',
                    'semanas',
                    'meses',
                ]),
            ],

            'version' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'cantidad.required' =>
                'Indicá la duración del seguimiento.',

            'cantidad.integer' =>
                'La cantidad debe ser un número entero.',

            'cantidad.min' =>
                'La cantidad debe ser mayor a cero.',

            'cantidad.max' =>
                'La cantidad supera el máximo permitido.',

            'unidad.required' =>
                'Seleccioná una unidad de tiempo.',

            'unidad.in' =>
                'La unidad de tiempo no es válida.',

            'version.required' =>
                'Falta la versión de la configuración.',
        ];
    }
}