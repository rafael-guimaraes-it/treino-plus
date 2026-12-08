<?php

namespace App\Services;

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
    private const TIPOS = ['sobrecarga', 'redundancia', 'equilibrio', 'recuperacao', 'volume', 'outro'];

    private const NIVEIS = ['atencao', 'dica', 'ok'];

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
            'dia_semana' => self::DIAS[$d->weekday], 'nome' => $d->name, 'foco' => $d->focus,
            'exercicios' => $d->exercises->map(fn ($e) => "{$e->name}: {$e->sets}x{$e->reps}")->all(),
        ])->all();

        $depois = collect($rascunho['dias'])->sortBy('dia_semana')->map(fn ($d) => [
            'dia_semana' => self::DIAS[$d['dia_semana']], 'nome' => $d['nome'], 'foco' => $d['foco'],
            'exercicios' => array_map(fn ($e) => "{$e['nome']}: {$e['series']}x{$e['repeticoes']}", $d['exercicios']),
        ])->values()->all();

        $dados = json_encode([
            'aluno' => ['objetivo' => $plan->goal, 'nivel' => $plan->level, 'equipamento' => $plan->equipment],
            'plano_antes' => $antes,
            'plano_depois' => $depois,
            'fatos_calculados' => $this->facts($rascunho['dias']),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt = <<<PROMPT
        Você é um personal trainer revisando a edição que um aluno fez no próprio plano de treino.
        Compare "plano_antes" e "plano_depois" e comente o que MUDOU e como isso afeta o treino.

        Observe principalmente:
        - sobrecarga: um grupo muscular trabalhado demais na semana ou num dia;
        - redundancia: um exercício que faz praticamente o mesmo trabalho de outro já presente;
        - recuperacao: o mesmo grupo muscular principal em dias seguidos;
        - equilibrio: grupos esquecidos ou desproporção (ex.: muito empurrar, pouco puxar);
        - volume: séries demais ou de menos para o nível do aluno.
        Os "fatos_calculados" estão corretos: use-os em vez de recontar.

        Dados:
        {$dados}

        Responda SOMENTE com JSON neste formato:
        {"resumo": "uma frase sobre a edição", "observacoes": [
          {"tipo": "sobrecarga|redundancia|recuperacao|equilibrio|volume|outro",
           "nivel": "atencao|dica|ok", "mensagem": "frase curta e específica", "dia": "nome do dia ou null"}
        ]}

        Regras:
        - No máximo 5 observações, das mais importantes para as menos.
        - Seja específico: cite os exercícios e os dias. Nada de conselho genérico.
        - Se a edição estiver boa, diga isso com uma observação de nivel "ok". Não invente problema.
        - Português do Brasil, falando direto com o aluno. Cada mensagem com até 200 caracteres.
        PROMPT;

        return $this->validate($this->gemini->generateJson($prompt));
    }

    /** Fatos que o código calcula melhor que a IA. */
    private function facts(array $dias): array
    {
        $porDia = collect($dias)->sortBy('dia_semana')->values();

        $seguidos = [];
        foreach ($porDia as $i => $d) {
            $prox = $porDia[$i + 1] ?? null;
            if ($prox && $prox['dia_semana'] === $d['dia_semana'] + 1) {
                $seguidos[] = "{$d['nome']} ({$d['foco']}) e {$prox['nome']} ({$prox['foco']})";
            }
        }

        return [
            'series_por_dia' => $porDia->mapWithKeys(fn ($d) => [$d['nome'] => array_sum(array_column($d['exercicios'], 'series'))])->all(),
            'series_na_semana' => $porDia->sum(fn ($d) => array_sum(array_column($d['exercicios'], 'series'))),
            'dias_de_treino_seguidos' => $seguidos,
        ];
    }

    /** Só passa o que tem a forma certa; o resto é descartado ou corrigido para o padrão. */
    private function validate(array $resposta): array
    {
        $observacoes = collect($resposta['observacoes'] ?? [])
            ->filter(fn ($o) => is_array($o) && is_string($o['mensagem'] ?? null) && trim($o['mensagem']) !== '')
            ->take(5)
            ->map(fn ($o) => [
                'tipo' => in_array($o['tipo'] ?? null, self::TIPOS, true) ? $o['tipo'] : 'outro',
                'nivel' => in_array($o['nivel'] ?? null, self::NIVEIS, true) ? $o['nivel'] : 'dica',
                'mensagem' => mb_substr(trim($o['mensagem']), 0, 240),
                'dia' => is_string($o['dia'] ?? null) && $o['dia'] !== 'null' ? mb_substr($o['dia'], 0, 80) : null,
            ])
            ->values()
            ->all();

        $resumo = is_string($resposta['resumo'] ?? null) ? mb_substr(trim($resposta['resumo']), 0, 240) : '';

        if (! $observacoes && $resumo === '') {
            throw new \UnexpectedValueException('Resposta da IA sem conteúdo aproveitável.');
        }

        return ['resumo' => $resumo, 'observacoes' => $observacoes];
    }
}
