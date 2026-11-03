<?php

namespace App\Http\Requests;

class ConfiguracionGeneralMoraRequest extends ClasificacionMoraRequest
{
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'temprana_hasta' => ['required', 'integer', 'min:0', 'max:2147483645'],
            'inicial_hasta' => ['required', 'integer', 'gt:temprana_hasta', 'max:2147483646'],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'inicial_hasta.gt' => 'El límite de mora inicial debe superar al de mora temprana.'];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'temprana_hasta' => 'límite de mora temprana', 'inicial_hasta' => 'límite de mora inicial'];
    }
}
