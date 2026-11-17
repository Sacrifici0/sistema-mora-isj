<?php

namespace App\Http\Requests;

use App\Services\Auditoria\Auditor;
use Illuminate\Foundation\Http\FormRequest;

class AuditoriaIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
            'user_id' => 'nullable|integer|exists:users,id',
            'entidad' => 'nullable|string|max:60',
            'tipo_operacion' => 'nullable|string|max:40',
            'resultado' => 'nullable|string|in:'.Auditor::EXITOSA.','.Auditor::FALLIDA,
            'q' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:10|max:100',
        ];
    }
}
