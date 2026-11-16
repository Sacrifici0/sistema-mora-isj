<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
{
    public const ROLES = ['ADMINISTRADOR', 'ANALISTA', 'NOTIFICADOR', 'APROBADOR'];

    public function authorize(): bool
    {
        return $this->user()->tienePermiso('administrar_usuarios');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $internos = [
            'debe_cambiar_password' => ['prohibited'], 'version_sesion' => ['prohibited'],
            'remember_token' => ['prohibited'], 'permisos' => ['prohibited'],
        ];
        if ($this->routeIs('usuarios.estado')) {
            return $internos + ['estado' => ['required', 'in:activo,inactivo']];
        }
        $password = ['required', 'string', 'min:12', 'max:128'];
        if ($this->routeIs('usuarios.password')) {
            return $internos + ['password' => $password];
        }

        return $internos + [
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'roles' => ['required', 'array', 'min:1', 'max:4'],
            'roles.*' => ['required', 'integer', 'distinct', Rule::exists('roles', 'id')->whereIn('nombre', self::ROLES)],
            'password' => $this->isMethod('post') ? $password : ['prohibited'],
            'estado' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'email' => 'Ingresá un correo válido.',
            'max' => 'El campo :attribute supera el máximo permitido (:max).',
            'min' => 'El campo :attribute no alcanza el mínimo permitido (:min).',
            'array' => 'Seleccioná una lista de roles.',
            'integer' => 'El rol debe ser un identificador válido.',
            'distinct' => 'No repitas el mismo rol.',
            'exists' => 'El rol seleccionado no está disponible.',
            'in' => 'El estado debe ser activo o inactivo.',
            'prohibited' => 'El campo :attribute no se puede modificar en esta operación.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
        ];
    }

    public function attributes(): array
    {
        return ['email' => 'correo', 'password' => 'contraseña', 'roles.*' => 'rol'];
    }
}
