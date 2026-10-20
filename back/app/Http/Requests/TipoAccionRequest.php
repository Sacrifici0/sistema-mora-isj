<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TipoAccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => [
                'required', 'string', 'max:120',
                Rule::unique('tipos_accion', 'nombre')->ignore($this->route('tipoAccion')),
            ],
            'descripcion' => 'nullable|string|max:500',
            'estado' => 'sometimes|in:activo,inactivo',
        ];
    }

    public function messages(): array
    {
        return ['nombre.unique' => 'Ya existe un tipo de acción con ese nombre.'];
    }

    public function attributes(): array
    {
        return ['nombre' => 'nombre', 'descripcion' => 'descripción', 'estado' => 'estado'];
    }
}
