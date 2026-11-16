<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UsuariosIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'in:activo,inactivo'],
            'rol_id' => ['nullable', 'integer', 'exists:roles,id'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'string' => 'La búsqueda debe ser texto.', 'max' => 'El campo :attribute supera el máximo permitido (:max).',
            'min' => 'El campo :attribute debe ser al menos :min.', 'integer' => 'El campo :attribute debe ser un número entero.',
            'exists' => 'El rol seleccionado no existe.', 'in' => 'El estado debe ser activo o inactivo.',
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'búsqueda', 'rol_id' => 'rol', 'page' => 'página', 'per_page' => 'cantidad por página'];
    }
}
