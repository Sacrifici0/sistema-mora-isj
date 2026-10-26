<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConsultaContribuyentesInstitucionalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->estado === 'activo'
            && $this->user()->roles()->where('nombre', 'ADMINISTRADOR')->exists();
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'cm' => ['sometimes', 'integer', 'min:0'],
            'numero_padron' => ['sometimes', 'string', 'max:255'],
            'nombre' => ['sometimes', 'string', 'max:255'],
            'localidad' => ['sometimes', 'string', 'max:255'],
            'tipo_padron' => ['sometimes', 'string', 'max:255'],
            'matricula' => [$this->route('origen') === 'SUCIVE' ? 'sometimes' : 'prohibited', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['page' => 'página', 'per_page' => 'registros por página', 'numero_padron' => 'número de padrón', 'tipo_padron' => 'tipo de padrón'];
    }
}
