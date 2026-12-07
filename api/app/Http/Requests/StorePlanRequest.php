<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida o plano que o front manda para salvar.
 *
 * Por que validar de novo se o plano veio da IA via nosso próprio /generate?
 * Porque, com o botão "Salvar" separado, o plano volta do NAVEGADOR — e tudo
 * que vem do cliente pode ter sido alterado. O backend nunca confia no front.
 */
class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // sem login ainda (limitação conhecida, ver README)
    }

    public function rules(): array
    {
        return [
            ...self::paramRules(),
            ...self::planStructureRules(),
            'dias.*.dia_semana' => 'required|integer|between:1,7|distinct',
        ];
    }

    /** Parâmetros do aluno — usados no /generate e no salvar. */
    public static function paramRules(): array
    {
        return [
            'goal' => 'required|string|in:hipertrofia,forca,emagrecimento,condicionamento',
            'level' => 'required|string|in:iniciante,intermediario,avancado',
            'equipment' => 'required|string|in:academia_completa,halteres,casa_sem_equipamento',
        ];
    }

    /**
     * Formato do plano. Reaproveitado para validar a SAÍDA da IA no /generate:
     * responseMimeType garante JSON, mas não garante que o JSON tenha a forma certa.
     */
    public static function planStructureRules(): array
    {
        return [
            'titulo' => 'required|string|max:120',
            'dias' => 'required|array|min:1|max:7',
            'dias.*.nome' => 'required|string|max:120',
            'dias.*.foco' => 'required|string|max:120',
            'dias.*.exercicios' => 'required|array|min:1|max:20',
            'dias.*.exercicios.*.nome' => 'required|string|max:120',
            'dias.*.exercicios.*.series' => 'required|integer|between:1,20',
            'dias.*.exercicios.*.repeticoes' => 'required|string|max:30',
            'dias.*.exercicios.*.descanso' => 'required|string|max:30',
        ];
    }
}
