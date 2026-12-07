<?php

namespace App\Http\Controllers;

use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function generate(Request $request, GeminiService $gemini): JsonResponse
    {
        // 1) Valida a entrada vinda do formulário do front.
        $data = $request->validate([
            'goal' => 'required|string|in:hipertrofia,forca,emagrecimento,condicionamento',
            'days_per_week' => 'required|integer|min:1|max:7',
            'level' => 'required|string|in:iniciante,intermediario,avancado',
            'equipment' => 'required|string|in:academia_completa,halteres,casa_sem_equipamento',
        ]);

        // 2) Monta o prompt e chama a IA.
        try {
            $plan = $gemini->generateJson($this->buildPrompt($data));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }

        // 3) Devolve o plano pro front.
        return response()->json($plan);
    }

    private function buildPrompt(array $data): string
    {
        $dias = $data['days_per_week'];

        return <<<PROMPT
        Você é um personal trainer experiente. Monte um plano de treino semanal.

        Parâmetros do aluno:
        - Objetivo: {$data['goal']}
        - Dias por semana: {$dias}
        - Nível: {$data['level']}
        - Equipamento disponível: {$data['equipment']}

        Responda SOMENTE com um JSON válido, exatamente neste formato:
        {
          "titulo": "título curto do plano",
          "dias": [
            {
              "nome": "ex: Dia A - Peito e Tríceps",
              "foco": "grupo(s) muscular(es) do dia",
              "exercicios": [
                { "nome": "nome do exercício", "series": 4, "repeticoes": "8-12", "descanso": "60s" }
              ]
            }
          ]
        }

        Regras:
        - Gere exatamente {$dias} dias de treino.
        - Use apenas exercícios compatíveis com o equipamento informado.
        - "series" deve ser um número; "repeticoes" e "descanso" são textos.
        PROMPT;
    }
}
