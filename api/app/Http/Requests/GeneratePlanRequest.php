<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Pedido de plano gerado pela IA: os mesmos parâmetros de um plano salvo, mais os dias da semana. */
class GeneratePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // rota já exige login
    }

    public function rules(): array
    {
        return [
            ...StorePlanRequest::paramRules(),
            // A quantidade de dias de treino é derivada dos dias escolhidos.
            'weekdays' => 'required|array|min:1|max:7',
            'weekdays.*' => 'required|integer|between:1,7|distinct',
        ];
    }
}
