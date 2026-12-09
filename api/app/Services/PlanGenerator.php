<?php

namespace App\Services;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiInvalidResponse;
use App\Http\Requests\StorePlanRequest;
use Illuminate\Support\Facades\Validator;

/**
 * Gera um plano de treino com a IA. Não grava nada: quem decide salvar é o usuário.
 *
 * Mesmo desenho do PlanReviewer e do LoadSuggester: o serviço monta o prompt, chama
 * a IA e confere a resposta; o controller só valida a entrada e devolve o JSON.
 */
class PlanGenerator
{
    private const DIAS_SEMANA = [
        1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta',
        5 => 'sexta', 6 => 'sábado', 7 => 'domingo',
    ];

    public function __construct(private GeminiService $gemini) {}

    /**
     * @param  list<int>  $weekdays  dias da semana escolhidos (1 = segunda ... 7 = domingo)
     * @return array{title: string, days: list<array>} o plano, com o dia da semana de cada treino
     *
     * @throws AiException
     */
    public function generate(Goal $goal, Level $level, Equipment $equipment, array $weekdays): array
    {
        $weekdays = collect($weekdays)->map(fn ($d) => (int) $d)->sort()->values()->all();

        $plan = $this->normalize($this->gemini->generateJson($this->prompt($goal, $level, $equipment, $weekdays)));

        // A SAÍDA da IA passa pelas mesmas regras de um plano vindo do navegador.
        $validator = Validator::make($plan, StorePlanRequest::planStructureRules());

        if ($validator->fails() || count($plan['days']) !== count($weekdays)) {
            throw new AiInvalidResponse('Plano fora do formato: '.json_encode([
                'erros' => $validator->errors()->all(),
                'plan' => $plan,
            ], JSON_UNESCAPED_UNICODE));
        }

        // Cada dia de treino ganha um dia da semana, em ordem (Dia A → 1º dia escolhido).
        // Isso é feito no código, não pela IA: é regra determinística, não precisa de "criatividade".
        foreach ($plan['days'] as $i => &$dia) {
            $dia['weekday'] = $weekdays[$i];
        }
        unset($dia);

        return $plan;
    }

    /**
     * Pequenas correções de tipo na saída da IA (ex.: "reps": 10 em vez de "10").
     * Barato de consertar aqui, e evita gastar cota gerando de novo por causa de um tipo.
     */
    private function normalize(array $plan): array
    {
        foreach ($plan['days'] ?? [] as $i => $dia) {
            foreach ($dia['exercises'] ?? [] as $j => $ex) {
                foreach (['reps', 'rest'] as $campo) {
                    if (isset($ex[$campo]) && is_numeric($ex[$campo])) {
                        $plan['days'][$i]['exercises'][$j][$campo] = (string) $ex[$campo];
                    }
                }
            }
        }

        return $plan;
    }

    private function prompt(Goal $goal, Level $level, Equipment $equipment, array $weekdays): string
    {
        $dias = count($weekdays);
        $nomes = implode(', ', array_map(fn ($d) => self::DIAS_SEMANA[$d], $weekdays));
        // Para a IA vai o texto ("Hipertrofia (ganhar massa)"), não o código ("hypertrophy").
        $objetivo = $goal->label();
        $nivel = $level->label();
        $equipamento = $equipment->label();

        return <<<PROMPT
        Você é um personal trainer experiente. Monte um plano de treino semanal.

        Parâmetros do aluno:
        - Objetivo: {$objetivo}
        - Nível: {$nivel}
        - Equipamento disponível: {$equipamento}
        - Dias de treino, em ordem: {$nomes} ({$dias} dias)

        Responda SOMENTE com um JSON válido, exatamente neste formato:
        {
          "title": "título curto do plano",
          "days": [
            {
              "name": "ex: Dia A - Peito e Tríceps",
              "focus": "grupo(s) muscular(es) do dia",
              "exercises": [
                { "name": "nome do exercício", "sets": 4, "reps": "8-12", "rest": "60s" }
              ]
            }
          ]
        }

        Regras:
        - Gere exatamente {$dias} dias de treino, na mesma ordem dos dias da semana informados.
        - Considere a recuperação muscular: em dias da semana consecutivos, evite treinar
          o mesmo grupo muscular principal.
        - Use apenas exercícios compatíveis com o equipamento informado.
        - "sets" deve ser um número; "reps" e "rest" são textos.
        PROMPT;
    }
}
