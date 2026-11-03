<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClasificacionMoraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $version = $this->isMethod('post') ? 'prohibited' : 'required';
        if ($this->isMethod('patch')) {
            return ['estado' => ['required', 'in:activo,inactivo'], 'version' => ['required', 'integer', 'min:1']];
        }

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'pad_tipo' => ['required', 'string', 'max:30'],
            'modo_codigos' => ['required', 'in:incluye,excluye'],
            // Límite acotado para la clave única JSONB y el formulario.
            'codigos' => ['required', 'array', 'min:1', 'max:50'],
            'codigos.*' => ['required', 'string', 'regex:/^[0-9]{1,20}$/D'],
            'estado' => ['required', 'in:activo,inactivo'],
            // null significa utilizar el perfil general, no copiarlo.
            'configuracion' => ['present', 'nullable', 'array:temprana_hasta,inicial_hasta'],
            'configuracion.temprana_hasta' => [Rule::requiredIf($this->input('configuracion') !== null), 'integer', 'min:0', 'max:2147483645'],
            'configuracion.inicial_hasta' => [Rule::requiredIf($this->input('configuracion') !== null), 'integer', 'gt:configuracion.temprana_hasta', 'max:2147483646'],
            'version' => [$version, 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'present' => 'Indicá una configuración específica o null para utilizar la general.',
            'required_with' => 'Indicá ambos límites de la configuración.',
            'string' => 'El campo :attribute debe ser texto.',
            'array' => 'El campo :attribute tiene un formato incorrecto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'in' => 'El valor de :attribute no está permitido.',
            'min' => 'El campo :attribute no alcanza el mínimo permitido (:min).',
            'max' => 'El campo :attribute supera el máximo permitido (:max).',
            'prohibited' => 'El campo :attribute no se admite al crear una clasificación.',
            'codigos.*.regex' => 'Cada código debe contener entre 1 y 20 dígitos.',
            'configuracion.inicial_hasta.gt' => 'El límite de mora inicial debe superar al de mora temprana.',
        ];
    }

    public function attributes(): array
    {
        return [
            'descripcion' => 'descripción', 'pad_tipo' => 'PADTIPO', 'modo_codigos' => 'regla de códigos',
            'codigos' => 'códigos', 'codigos.*' => 'código', 'configuracion' => 'configuración',
            'configuracion.temprana_hasta' => 'límite de mora temprana',
            'configuracion.inicial_hasta' => 'límite de mora inicial', 'version' => 'versión',
        ];
    }
}
