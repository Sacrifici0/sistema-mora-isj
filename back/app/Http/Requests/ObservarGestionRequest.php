<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ObservarGestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tienePermiso('validar_acciones') ?? false;
    }

    public function rules(): array
    {
        return [
            'observacion' => [
                'required',
                'string',
                'min:5',
                'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'observacion.required' => 'Debés indicar el motivo de la observación.',
            'observacion.min' => 'El motivo debe tener al menos 5 caracteres.',
            'observacion.max' => 'El motivo no puede superar los 2000 caracteres.',
        ];
    }
}
