<?php

namespace App\Http\Requests;

use App\Models\Reporte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReporteRequest extends FormRequest
{
    public function authorize(): bool
{
    $usuario = $this->user();

    if (! $usuario) {
        return false;
    }

    $tipo = $this->input('tipo');

    if ($tipo === Reporte::TIPO_CARTERA) {
        return Reporte::puedeExportar(
            $usuario,
            $tipo
        );
    }

    // Los tipos no implementados serán rechazados
    // por las reglas de validación.
    return true;
}

    public function rules(): array
    {
        $reglas = [
            'tipo' => [
                'required',
                'string',
                Rule::in([
                    Reporte::TIPO_CARTERA,
                ]),
            ],

            'parametros' => [
                'present',
                'array',
            ],
        ];

        if ($this->input('tipo') === Reporte::TIPO_CARTERA) {
            $reglasCartera = app(
                CarteraIndexRequest::class
            )->rules();

            unset($reglasCartera['per_page']);

            $reglas['parametros'] = [
                'present',
                'array:'.implode(
                    ',',
                    array_keys($reglasCartera)
                ),
            ];

            foreach ($reglasCartera as $campo => $regla) {
                $reglas["parametros.{$campo}"] = $regla;
            }
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'tipo.required' =>
                'Debe seleccionar un tipo de reporte.',

            'tipo.in' =>
                'El tipo de reporte seleccionado no está disponible.',

            'parametros.present' =>
                'Debe proporcionar los parámetros del reporte.',

            'parametros.array' =>
                'Los parámetros del reporte no son válidos.',
        ];
    }
}