<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edição de um plano salvo. Mesmo formato do plano gerado/salvo, mais:
 *  - "versao": a versão do plano que a pessoa abriu para editar (controle otimista);
 *  - "id" em dias e exercícios que já existem (sem id = novo).
 * Objetivo, nível e equipamento não mudam aqui: são o contexto em que a IA gerou o plano.
 */
class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quem pode editar é decidido pela policy na rota
    }

    public function rules(): array
    {
        return [
            ...StorePlanRequest::planStructureRules(),
            'version' => 'required|integer|min:1',
            'days.*.id' => 'nullable|integer',
            'days.*.weekday' => 'required|integer|between:1,7|distinct',
            'days.*.exercises.*.id' => 'nullable|integer',
        ];
    }

    public function messages(): array
    {
        return [
            'days.*.weekday.distinct' => 'Dois treinos no mesmo dia da semana.',
            'days.*.exercises.required' => 'Cada dia precisa de pelo menos um exercício.',
            'days.*.exercises.min' => 'Cada dia precisa de pelo menos um exercício.',
            'days.*.exercises.*.name.required' => 'Exercício sem nome.',
            'days.*.exercises.*.sets.between' => 'Séries entre 1 e 20.',
            'days.*.exercises.*.reps.required' => 'Informe as repetições.',
            'days.*.exercises.*.rest.required' => 'Informe o descanso.',
            'days.*.name.required' => 'Dia sem nome.',
            'days.*.focus.required' => 'Informe o foco do dia.',
            'title.required' => 'O plano precisa de um título.',
        ];
    }
}
