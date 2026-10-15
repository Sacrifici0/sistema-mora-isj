<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Integrations\Institucional\EndpointsInstitucionales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PruebaApiInstitucionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->estado === 'activo'
            && $this->user()->roles()->where('nombre', 'ADMINISTRADOR')->exists();
    }

    public function rules(): array
    {
        $endpoint = $this->input('endpoint');
        $conFechas = is_string($endpoint)
            && (EndpointsInstitucionales::CATALOGO[$endpoint]['requiere_fechas'] ?? false);

        return [
            'endpoint' => ['required', 'string', Rule::in(array_keys(EndpointsInstitucionales::CATALOGO))],
            'fecha_desde' => [$conFechas ? 'required' : 'prohibited', 'date_format:Y-m-d'],
            'fecha_hasta' => [$conFechas ? 'required' : 'prohibited', 'date_format:Y-m-d', 'after:fecha_desde'],
        ];
    }

    public function attributes(): array
    {
        return ['endpoint' => 'endpoint', 'fecha_desde' => 'fecha inicial', 'fecha_hasta' => 'fecha final'];
    }
}
