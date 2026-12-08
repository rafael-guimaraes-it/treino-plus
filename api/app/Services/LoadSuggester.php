<?php

namespace App\Services;

use App\Enums\SuggestionSource;
use App\Exceptions\Ai\AiException;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sugere a carga de cada exercício de uma sessão.
 *
 * Híbrido, de propósito:
 *  - A REGRA (ProgressionRule) calcula a base. É determinística, grátis e testável.
 *  - A IA recebe o histórico + a base e pode ajustar, explicando o porquê.
 *  - O código VALIDA a resposta da IA contra limites. Fora dos limites, com erro
 *    ou com a cota estourada, vale a regra. A IA nunca tem a palavra final sobre um número.
 */
class LoadSuggester
{
    private const TREINOS_NO_HISTORICO = 3;

    public function __construct(
        private TrainingHistory $history,
        private ProgressionRule $rule,
        private GeminiService $gemini,
    ) {}

    /** Calcula e grava as sugestões. Devolve a fonte usada, ou null (sem histórico). */
    public function suggestFor(WorkoutSession $session): ?SuggestionSource
    {
        $session->loadMissing('exercises');
        $historico = $this->history->recentSetsBefore($session, self::TREINOS_NO_HISTORICO);

        // 1) Base pela regra, só para exercícios com histórico de carga.
        $base = [];
        foreach ($session->exercises as $ex) {
            $sugestao = $this->rule->suggest($historico[$ex->id] ?? [], $ex->reps, $ex->sets);
            if ($sugestao) {
                $base[$ex->id] = $sugestao;
            }
        }

        if (! $base) {
            return null; // primeiro treino: não há o que sugerir ainda
        }

        // 2) IA ajusta; se a IA falhar (cota, fora do ar, resposta ruim), fica a regra.
        //    Bug no nosso código NÃO cai aqui: continua sendo erro 500, visível no log.
        $daIa = [];
        try {
            $daIa = $this->askAi($session, $historico, $base);
        } catch (AiException $e) {
            report($e); // a regra cobre: a sugestão sai mesmo sem a IA
        }

        // 3) Grava: o que a IA sugeriu e passou na validação; o resto, a regra.
        DB::transaction(function () use ($session, $base, $daIa) {
            foreach ($session->exercises as $ex) {
                if (! isset($base[$ex->id])) {
                    continue;
                }
                $final = $daIa[$ex->id] ?? $base[$ex->id];
                $ex->update([
                    'suggested_load_kg' => $final['load_kg'],
                    'suggested_reps' => $final['reps'],
                    'suggestion_reason' => mb_substr($final['reason'], 0, 255),
                    'suggestion_source' => isset($daIa[$ex->id]) ? SuggestionSource::Ai : SuggestionSource::Rule,
                ]);
            }
        });

        return $daIa ? SuggestionSource::Ai : SuggestionSource::Rule;
    }

    /** @return array<int, array{carga_kg: float, reps: string, motivo: string}> só as sugestões válidas */
    private function askAi(WorkoutSession $session, array $historico, array $base): array
    {
        $exercicios = $session->exercises->filter(fn (SessionExercise $ex) => isset($base[$ex->id]));

        $dados = $exercicios->map(fn (SessionExercise $ex) => [
            'id' => $ex->id,
            'exercise' => $ex->name,
            'planned_sets' => $ex->sets,
            'planned_reps' => $ex->reps,
            'history_most_recent_first' => $historico[$ex->id],
            'rule_suggestion' => $base[$ex->id],
            'load_limits_kg' => ProgressionRule::limites(ProgressionRule::cargaDeTrabalho($historico[$ex->id][0]['sets'])),
        ])->values()->all();

        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt = <<<PROMPT
        Você é um treinador de musculação. Para cada exercício abaixo, sugira a carga e as reps
        do próximo treino, com base no histórico (até {$this->treinos()} treinos, o mais recente primeiro).

        Cada exercício já tem uma "rule_suggestion" (dupla progressão). Use-a como ponto de partida:
        mantenha se fizer sentido, ou ajuste se o histórico mostrar algo que a regra não vê
        (ex.: reps caindo muito entre as séries, estagnação de vários treinos, grande melhora).

        Dados:
        {$json}

        Responda SOMENTE com JSON neste formato:
        {"suggestions": [{"id": 1, "load_kg": 32.5, "reps": "8-12", "reason": "frase curta"}]}

        Regras obrigatórias:
        - "load_kg" dentro de "load_limits_kg" (min e max) e múltiplo de 0.5.
        - "reps": um número ("10") ou uma faixa ("8-12").
        - "reason": uma frase em português, no máximo 140 caracteres, falando direto com o aluno.
        - Um item para cada id recebido, e nenhum id a mais.
        PROMPT;

        $resposta = $this->gemini->generateJson($prompt);

        return $this->validate($resposta, $historico, $base);
    }

    /** Aceita só o que passa nos limites. Item inválido é descartado (e cai na regra). */
    private function validate(array $resposta, array $historico, array $base): array
    {
        $validas = [];

        foreach ($resposta['suggestions'] ?? [] as $s) {
            $id = $s['id'] ?? null;
            $carga = $s['load_kg'] ?? null;
            $reps = (string) ($s['reps'] ?? '');
            $motivo = trim((string) ($s['reason'] ?? ''));

            if (! is_int($id) || ! isset($base[$id]) || ! is_numeric($carga) || $motivo === '') {
                continue;
            }

            $carga = (float) $carga;
            $limites = ProgressionRule::limites(ProgressionRule::cargaDeTrabalho($historico[$id][0]['sets']));

            $dentroDosLimites = $carga >= $limites['min'] && $carga <= $limites['max'];
            $multiploDeMeio = fmod($carga * 2, 1.0) === 0.0;
            $repsValidas = (bool) preg_match('/^\d{1,2}(-\d{1,2})?$/', $reps);

            if (! $dentroDosLimites || ! $multiploDeMeio || ! $repsValidas) {
                Log::info('Sugestão da IA descartada (fora dos limites)', ['id' => $id, 'suggestion' => $s, 'limites' => $limites]);

                continue;
            }

            $validas[$id] = ['load_kg' => $carga, 'reps' => $reps, 'reason' => mb_substr($motivo, 0, 160)];
        }

        return $validas;
    }

    private function treinos(): int
    {
        return self::TREINOS_NO_HISTORICO;
    }
}
