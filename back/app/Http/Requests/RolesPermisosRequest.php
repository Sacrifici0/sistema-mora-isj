<?php

namespace App\Http\Requests;

use App\Services\Seguridad\CatalogoPermisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RolesPermisosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('administrar_roles_permisos');
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'size:64'],
            'roles' => ['required', 'array', 'size:3'],
            'roles.*' => ['required', 'array:id,permisos'],
            'roles.*.id' => ['required', 'integer', 'distinct', Rule::exists('roles', 'id')->whereIn('nombre', ['ANALISTA', 'NOTIFICADOR', 'APROBADOR'])],
            'roles.*.permisos' => ['present', 'array', 'max:'.count(CatalogoPermisos::EDITABLES)],
            'roles.*.permisos.*' => ['required', 'string', Rule::in(array_keys(CatalogoPermisos::EDITABLES))],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'present' => 'Indicá la lista de permisos, aunque esté vacía.',
            'array' => 'El formato de :attribute no es válido.',
            'integer' => 'El identificador de rol debe ser un número entero.',
            'string' => 'El campo :attribute debe ser texto.',
            'size' => 'El campo :attribute debe contener :size elementos o caracteres.',
            'max' => 'La lista de permisos supera el máximo permitido.',
            'distinct' => 'Cada rol debe aparecer una sola vez.',
            'exists' => 'Solo se pueden editar los roles Analista, Notificador y Aprobador.',
            'in' => 'El permiso seleccionado no es editable.',
        ];
    }
}
