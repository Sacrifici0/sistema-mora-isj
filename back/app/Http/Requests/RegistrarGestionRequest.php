<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarGestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tienePermiso('registrar_acciones') ?? false;
    }

    public function rules(): array
    {
        return [
            'deuda_id' => ['required', 'integer', 'exists:deudas,id'],
            'tipo_accion_id' => ['required', 'integer', 'exists:tipos_accion,id'],
            'canal_id' => ['nullable', 'integer', 'exists:canales,id'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'hubo_respuesta' => ['required', 'boolean'],
            'respuesta' => ['nullable', 'string', 'max:255'],
        ];
    }
}