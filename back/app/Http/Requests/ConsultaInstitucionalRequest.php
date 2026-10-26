<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConsultaInstitucionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->estado === 'activo'
            && $this->user()->roles()->where('nombre', 'ADMINISTRADOR')->exists();
    }

    public function rules(): array
    {
        $canceladas = $this->route('consulta') === 'canceladas';
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'cm' => ['sometimes', 'integer', 'min:0'],
            'numero_padron' => ['sometimes', 'string', 'max:255'],
            'nombre' => ['sometimes', 'string', 'max:255'],
            'localidad' => ['sometimes', 'string', 'max:255'],
            'tipo_padron' => ['sometimes', 'string', 'max:255'],
            'matricula' => [$this->route('origen') === 'SUCIVE' ? 'sometimes' : 'prohibited', 'string', 'max:255'],
            'documento' => [$this->route('consulta') !== 'contribuyentes' ? 'sometimes' : 'prohibited', 'string', 'max:255'],
            'convenio' => [$this->route('consulta') === 'pendientes' ? 'sometimes' : 'prohibited', Rule::in(['SI', 'NO'])],
            'numero_cobro' => [$canceladas ? 'sometimes' : 'prohibited', 'string', 'max:255'],
            'fecha_desde' => [$canceladas ? 'required' : 'prohibited', 'date_format:Y-m-d'],
            'fecha_hasta' => [$canceladas ? 'required' : 'prohibited', 'date_format:Y-m-d', 'after:fecha_desde'],
        ];
    }

    public function attributes(): array
    {
        return ['page' => 'página', 'per_page' => 'registros por página', 'numero_padron' => 'número de padrón', 'tipo_padron' => 'tipo de padrón',
            'numero_cobro' => 'número de cobro', 'fecha_desde' => 'fecha inicial', 'fecha_hasta' => 'fecha final'];
    }
}
