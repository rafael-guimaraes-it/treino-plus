<?php

namespace App\Http\Requests;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'days.*.weekday' => 'required|integer|between:1,7|distinct',
        ];
    }

    /** Parâmetros do aluno — usados no /generate e no salvar. */
    public static function paramRules(): array
    {
        return [
            // A lista de valores válidos vem dos enums: é a mesma que o front recebe em /api/options.
            'goal' => ['required', Rule::enum(Goal::class)],
            'level' => ['required', Rule::enum(Level::class)],
            'equipment' => ['required', Rule::enum(Equipment::class)],
        ];
    }

    /**
     * Formato do plano. Reaproveitado para validar a SAÍDA da IA no /generate:
     * responseMimeType garante JSON, mas não garante que o JSON tenha a forma certa.
     */
    public static function planStructureRules(): array
    {
        return [
            'title' => 'required|string|max:120',
            'days' => 'required|array|min:1|max:7',
            'days.*.name' => 'required|string|max:120',
            'days.*.focus' => 'required|string|max:120',
            'days.*.exercises' => 'required|array|min:1|max:20',
            'days.*.exercises.*.name' => 'required|string|max:120',
            'days.*.exercises.*.sets' => 'required|integer|between:1,20',
            'days.*.exercises.*.reps' => 'required|string|max:30',
            'days.*.exercises.*.rest' => 'required|string|max:30',
        ];
    }
}
