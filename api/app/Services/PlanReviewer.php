<?php

namespace App\Services;

use App\Enums\ReviewNoteLevel;
use App\Enums\ReviewNoteType;
use App\Exceptions\Ai\AiInvalidResponse;
use App\Models\WorkoutPlan;

/**
 * Opinião da IA sobre a edição de um plano: sobrecarga de um grupo muscular,
 * exercício que repete o trabalho de outro, dias seguidos com o mesmo foco...
 *
 * É CONSULTIVA: não bloqueia nem altera nada. Quem decide é a pessoa.
 * A IA recebe o plano ANTES e DEPOIS da edição (para comentar a mudança, não o
 * plano inteiro de novo) e alguns fatos calculados em código (séries por dia,
 * dias seguidos), para não ter que "contar" — contar é onde modelo de linguagem erra.
 */
class PlanReviewer
{
    private const DIAS = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];

    public function __construct(private GeminiService $gemini) {}

    /**
     * @param  array  $rascunho  o plano editado, no formato da API (titulo, dias[...])
     * @return array{resumo: string, observacoes: list<array{tipo: string, nivel: string, mensagem: string, dia: ?string}>}
     */
    public function review(WorkoutPlan $plan, array $rascunho): array
    {
        $plan->loadMissing('days.exercises');

        $antes = $plan->days->map(fn ($d) => [
            'weekday' => self::DIAS[$d->weekday], 'name' => $d->name, 'focus' => $d->focus,
            'exercises' => $d->exercises->map(fn ($e) => "{$e->name}: {$e->sets}x{$e->reps}")->all(),
        ])->all();

        $depois = collect($rascunho['days'])->sortBy('weekday')->map(fn ($d) => [
            'weekday' => self::DIAS[$d['weekday']], 'name' => $d['name'], 'focus' => $d['focus'],
            'exercises' => array_map(fn ($e) => "{$e['name']}: {$e['sets']}x{$e['reps']}", $d['exercises']),
        ])->values()->all();

        $dados = json_encode([
            'student' => ['goal' => $plan->goal->label(), 'level' => $plan->level->label(), 'equipment' => $plan->equipment->label()],
            'plan_before' => $antes,
            'plan_after' => $depois,
            'computed_facts' => $this->facts($rascunho['days']),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt = <<<PROMPT
        Você é um personal trainer revisando a edição que um aluno fez no próprio plano de treino.
        Compare "plan_before" e "plan_after" e comente o que MUDOU e como isso afeta o treino.

        Observe principalmente:
        - overload: um grupo muscular trabalhado demais na semana ou num dia;
        - redundancy: um exercício que faz praticamente o mesmo trabalho de outro já presente;
        - recovery: o mesmo grupo muscular principal em dias seguidos;
        - balance: grupos esquecidos ou desproporção (ex.: muito empurrar, pouco puxar);
        - volume: séries demais ou de menos para o nível do aluno.
        Os "computed_facts" estão corretos: use-os em vez de recontar.

        Dados:
        {$dados}

        Responda SOMENTE com JSON neste formato:
        {"summary": "uma frase sobre a edição", "notes": [
          {"type": "overload|redundancy|recovery|balance|volume|other",
           "level": "warning|tip|ok", "message": "frase curta e específica", "day": "nome do dia ou null"}
        ]}

        Regras:
        - No máximo 5 observações, das mais importantes para as menos.
        - Seja específico: cite os exercícios e os dias. Nada de conselho genérico.
        - Se a edição estiver boa, diga isso com uma observação de level "ok". Não invente problema.
        - Português do Brasil, falando direto com o aluno. Cada "message" com até 200 caracteres.
        PROMPT;

        return $this->validate($this->gemini->generateJson($prompt));
    }

    /** Fatos que o código calcula melhor que a IA. */
    private function facts(array $dias): array
    {
        $porDia = collect($dias)->sortBy('weekday')->values();

        $seguidos = [];
        foreach ($porDia as $i => $d) {
            $prox = $porDia[$i + 1] ?? null;
            if ($prox && $prox['weekday'] === $d['weekday'] + 1) {
                $seguidos[] = "{$d['name']} ({$d['focus']}) e {$prox['name']} ({$prox['focus']})";
            }
        }

        return [
            'sets_per_day' => $porDia->mapWithKeys(fn ($d) => [$d['name'] => array_sum(array_column($d['exercises'], 'sets'))])->all(),
            'sets_per_week' => $porDia->sum(fn ($d) => array_sum(array_column($d['exercises'], 'sets'))),
            'consecutive_training_days' => $seguidos,
        ];
    }

    /** Só passa o que tem a forma certa; o resto é descartado ou corrigido para o padrão. */
    private function validate(array $resposta): array
    {
        $observacoes = collect($resposta['notes'] ?? [])
            ->filter(fn ($o) => is_array($o) && is_string($o['message'] ?? null) && trim($o['message']) !== '')
            ->take(5)
            ->map(fn ($o) => [
                // Valor fora da lista vira o padrão, em vez de derrubar a resposta inteira.
                'type' => ReviewNoteType::tryFrom((string) ($o['type'] ?? '')) ?? ReviewNoteType::Other,
                'level' => ReviewNoteLevel::tryFrom((string) ($o['level'] ?? '')) ?? ReviewNoteLevel::Tip,
                'message' => mb_substr(trim($o['message']), 0, 240),
                'day' => is_string($o['day'] ?? null) && $o['day'] !== 'null' ? mb_substr($o['day'], 0, 80) : null,
            ])
            ->values()
            ->all();

        $resumo = is_string($resposta['summary'] ?? null) ? mb_substr(trim($resposta['summary']), 0, 240) : '';

        if (! $observacoes && $resumo === '') {
            throw new AiInvalidResponse('Opinião sem conteúdo aproveitável: '.json_encode($resposta, JSON_UNESCAPED_UNICODE));
        }

        return ['summary' => $resumo, 'notes' => $observacoes];
    }
}
