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
            'versao' => 'required|integer|min:1',
            'dias.*.id' => 'nullable|integer',
            'dias.*.dia_semana' => 'required|integer|between:1,7|distinct',
            'dias.*.exercicios.*.id' => 'nullable|integer',
        ];
    }

    public function messages(): array
    {
        return [
            'dias.*.dia_semana.distinct' => 'Dois treinos no mesmo dia da semana.',
            'dias.*.exercicios.required' => 'Cada dia precisa de pelo menos um exercício.',
            'dias.*.exercicios.min' => 'Cada dia precisa de pelo menos um exercício.',
            'dias.*.exercicios.*.nome.required' => 'Exercício sem nome.',
            'dias.*.exercicios.*.series.between' => 'Séries entre 1 e 20.',
            'dias.*.exercicios.*.repeticoes.required' => 'Informe as repetições.',
            'dias.*.exercicios.*.descanso.required' => 'Informe o descanso.',
            'dias.*.nome.required' => 'Dia sem nome.',
            'dias.*.foco.required' => 'Informe o foco do dia.',
            'titulo.required' => 'O plano precisa de um título.',
        ];
    }
}
