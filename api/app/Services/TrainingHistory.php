<?php

namespace App\Services;

use App\Models\SessionSet;
use App\Models\WorkoutSession;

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
     * Uma consulta só para todos os exercícios (em vez de uma por exercício,
     * o problema N+1). Liga pelo exercício do plano (plan_exercise_id): troca
     * de plano começa um histórico novo, mesmo com exercício de nome igual.
     *
     * @return array<int, array{data: string, series: array}> por id de session_exercise
     */
    public function lastSetsBefore(WorkoutSession $session): array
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

        foreach ($linhas->groupBy('plan_exercise_id') as $planExerciseId => $series) {
            $dataMaisRecente = $series->first()->date; // já vem ordenado da mais recente
            $sessionExerciseId = $porExercicioDoPlano[$planExerciseId]->id;

            $resultado[$sessionExerciseId] = [
                'data' => $dataMaisRecente,
                'series' => $series
                    ->where('date', $dataMaisRecente)
                    ->map(fn ($s) => [
                        'serie' => (int) $s->set_number,
                        // consulta com join não passa pelos casts do model: converte aqui
                        'carga_kg' => $s->load_kg === null ? null : (float) $s->load_kg,
                        'reps' => (int) $s->reps,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return $resultado;
    }
}
