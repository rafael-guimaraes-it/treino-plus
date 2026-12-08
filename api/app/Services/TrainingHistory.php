<?php

namespace App\Services;

use App\Models\SessionSet;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use Illuminate\Support\Collection;

/**
 * Consultas ao histórico de treinos.
 * Fica fora do controller porque a IA vai precisar do mesmo histórico
 * quando for sugerir a progressão de carga.
 */
class TrainingHistory
{
    /**
     * Para cada exercício da sessão, as séries da última vez que ele foi feito
     * ANTES da data dessa sessão.
     *
     * @return array<int, array{data: string, series: array}> por id de session_exercise
     */
    public function lastSetsBefore(WorkoutSession $session): array
    {
        return array_map(fn ($treinos) => $treinos[0], $this->recentSetsBefore($session, 1));
    }

    /**
     * Para cada exercício da sessão, os últimos $quantos treinos ANTES da data
     * dessa sessão, do mais recente para o mais antigo.
     *
     * Uma consulta só para todos os exercícios (em vez de uma por exercício,
     * o problema N+1). Liga pelo exercício do plano (plan_exercise_id): troca
     * de plano começa um histórico novo, mesmo com exercício de nome igual.
     *
     * @return array<int, list<array{data: string, series: array}>> por id de session_exercise
     */
    public function recentSetsBefore(WorkoutSession $session, int $quantos): array
    {
        $porExercicioDoPlano = $session->exercises
            ->whereNotNull('plan_exercise_id')
            ->keyBy('plan_exercise_id');

        if ($porExercicioDoPlano->isEmpty()) {
            return [];
        }

        $linhas = SessionSet::query()
            ->join('session_exercises as se', 'se.id', '=', 'session_sets.session_exercise_id')
            ->join('workout_sessions as ws', 'ws.id', '=', 'se.workout_session_id')
            ->whereIn('se.plan_exercise_id', $porExercicioDoPlano->keys())
            ->where('ws.date', '<', $session->date)
            ->orderByDesc('ws.date')
            ->orderBy('session_sets.set_number')
            ->get(['se.plan_exercise_id', 'ws.date', 'session_sets.set_number', 'session_sets.load_kg', 'session_sets.reps']);

        $resultado = [];

        foreach ($linhas->groupBy('plan_exercise_id') as $planExerciseId => $doExercicio) {
            $sessionExerciseId = $porExercicioDoPlano[$planExerciseId]->id;

            $resultado[$sessionExerciseId] = $doExercicio
                ->groupBy('date') // mantém a ordem: mais recente primeiro
                ->take($quantos)
                ->map(fn ($series, $data) => [
                    'data' => $data,
                    'series' => $series->map(fn ($s) => [
                        'serie' => (int) $s->set_number,
                        // consulta com join não passa pelos casts do model: converte aqui
                        'carga_kg' => $s->load_kg === null ? null : (float) $s->load_kg,
                        'reps' => (int) $s->reps,
                    ])->values()->all(),
                ])
                ->values()
                ->all();
        }

        return $resultado;
    }

    /**
     * Evolução de cada exercício de um plano: um ponto por treino realizado.
     * Uma consulta só para o plano inteiro, como em lastSetsBefore().
     *
     * @return array<int, array> um item por exercício do plano, na ordem dos dias
     */
    public function progressFor(WorkoutPlan $plan): array
    {
        $plan->loadMissing('days.exercises');
        $exercicios = $plan->days->flatMap(fn ($day) => $day->exercises->map(fn ($ex) => [
            'id' => $ex->id,
            'nome' => $ex->name,
            'dia_nome' => $day->name,
            'dia_semana' => $day->weekday,
        ]));

        $series = SessionSet::query()
            ->join('session_exercises as se', 'se.id', '=', 'session_sets.session_exercise_id')
            ->join('workout_sessions as ws', 'ws.id', '=', 'se.workout_session_id')
            ->whereIn('se.plan_exercise_id', $exercicios->pluck('id'))
            ->orderBy('ws.date')
            ->get(['se.plan_exercise_id', 'ws.date', 'session_sets.load_kg', 'session_sets.reps'])
            ->groupBy('plan_exercise_id');

        return $exercicios->map(fn ($ex) => [
            ...$ex,
            'pontos' => ($series[$ex['id']] ?? collect())
                ->groupBy('date')
                ->map(fn (Collection $doDia, string $data) => $this->resumoDoTreino($data, $doDia))
                ->values()
                ->all(),
        ])->all();
    }

    /** Resume as séries de um exercício num dia de treino. */
    private function resumoDoTreino(string $data, Collection $series): array
    {
        $comCarga = $series->filter(fn ($s) => $s->load_kg !== null)
            ->map(fn ($s) => ['kg' => (float) $s->load_kg, 'reps' => (int) $s->reps]);

        // Melhor série = maior carga; empate, mais reps.
        $melhor = $comCarga->sortBy([['kg', 'desc'], ['reps', 'desc']])->first();

        // 1RM estimado (fórmula de Epley): carga × (1 + reps/30). Só com até 12 reps:
        // acima disso a estimativa perde precisão. Séries com 0 reps não contam.
        $e1rm = $comCarga
            ->filter(fn ($s) => $s['reps'] >= 1 && $s['reps'] <= 12)
            ->map(fn ($s) => $s['kg'] * (1 + $s['reps'] / 30))
            ->max();

        return [
            'data' => $data,
            'series' => $series->count(),
            'carga_max' => $melhor['kg'] ?? null,
            'reps_na_carga_max' => $melhor['reps'] ?? null,
            'e1rm' => $e1rm === null ? null : round($e1rm, 1),
            'volume_kg' => $comCarga->isEmpty() ? null : round($comCarga->sum(fn ($s) => $s['kg'] * $s['reps']), 1),
            'reps_total' => (int) $series->sum('reps'),
        ];
    }
}
