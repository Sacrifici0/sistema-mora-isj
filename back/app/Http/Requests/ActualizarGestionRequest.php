<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActualizarGestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'hubo_respuesta' => [
                'required',
                'boolean',
            ],

            'respuesta' => [
                'nullable',
                'required_if:hubo_respuesta,true',
                'string',
                Rule::in([
                    'SIN_RESPUESTA',
                    'PROMESA_PAGO',
                    'PROMESA_CONCURRENCIA',
                    'DESCONOCE_DEUDA',
                    'PAGO_INFORMADO',
                    'SOLICITA_INFORMACION',
                    'RECHAZA_GESTION',
                ]),
            ],

            'resultado' => [
                'nullable',
                'string',
                Rule::in([
                    'PENDIENTE',
                    'PAGO_REALIZADO',
                    'COMPROMISO_CUMPLIDO',
                    'COMPROMISO_INCUMPLIDO',
                    'SIN_RESULTADO',
                    'REQUIERE_SEGUIMIENTO',
                    'DERIVADO',
                ]),
            ],

            'descripcion' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }
}
