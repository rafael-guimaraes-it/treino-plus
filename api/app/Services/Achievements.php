<?php

namespace App\Services;

use App\Enums\RecordType;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Conquistas de um treino: o que merece ser comemorado.
 *
 * Tudo sai dos dados, nada é genérico: comemoração em todo treino vira ruído
 * e deixa de significar alguma coisa. Por isso, por exemplo, o primeiro treino
 * de um exercício NÃO é recorde (seria "recorde" toda vez que algo começa).
 */
class Achievements
{
    public function __construct(private ProgressionRule $rule) {}

    /**
     * Melhores marcas de cada exercício ANTES da data da sessão.
     * Uma consulta agregada no banco (MAX), para todos os exercícios de uma vez.
     *
     * @return array<int, array{carga: ?float, e1rm: ?float, reps_sem_carga: ?int}> por id de session_exercise
     */
    public function bestsBefore(WorkoutSession $session): array
    {
        $porExercicioDoPlano = $session->exercises->whereNotNull('plan_exercise_id')->keyBy('plan_exercise_id');

        if ($porExercicioDoPlano->isEmpty()) {
            return [];
        }

        $linhas = DB::table('session_sets')
            ->join('session_exercises as se', 'se.id', '=', 'session_sets.session_exercise_id')
            ->join('workout_sessions as ws', 'ws.id', '=', 'se.workout_session_id')
            ->whereIn('se.plan_exercise_id', $porExercicioDoPlano->keys())
            ->where('ws.date', '<', $session->date)
            ->groupBy('se.plan_exercise_id')
            ->select('se.plan_exercise_id')
            ->selectRaw('MAX(session_sets.load_kg) as max_load')
            // 1RM estimado (Epley) só com 1 a 12 reps, como na tela de progresso
            ->selectRaw('MAX(CASE WHEN session_sets.reps BETWEEN 1 AND 12 THEN session_sets.load_kg * (1 + session_sets.reps / 30.0) END) as e1rm')
            ->selectRaw('MAX(CASE WHEN session_sets.load_kg IS NULL THEN session_sets.reps END) as bodyweight_reps')
            ->get();

        $resultado = [];
        foreach ($linhas as $l) {
            $resultado[$porExercicioDoPlano[$l->plan_exercise_id]->id] = [
                'load' => $l->max_load === null ? null : (float) $l->max_load,
                'e1rm' => $l->e1rm === null ? null : (float) $l->e1rm,
                'bodyweight_reps' => $l->bodyweight_reps === null ? null : (int) $l->bodyweight_reps,
            ];
        }

        return $resultado;
    }

    /**
     * Conquistas de um exercício neste treino.
     *
     * @param  array|null  $antes  melhores marcas anteriores (bestsBefore); null = primeira vez
     */
    public function forExercise(SessionExercise $ex, ?array $antes): array
    {
        $series = $ex->performedSets->map(fn ($s) => [
            'set_number' => $s->set_number, 'load_kg' => $s->load_kg, 'reps' => $s->reps,
        ])->all();

        return [
            'record' => $antes ? $this->record($series, $antes) : null,
            'ready_to_progress' => $this->readyToProgress($ex, $series),
        ];
    }

    /** Recorde: maior carga; senão, maior 1RM estimado (mais reps com a mesma carga); sem carga, mais reps numa série. */
    private function record(array $series, array $antes): ?array
    {
        $comCarga = array_filter($series, fn ($s) => $s['load_kg'] !== null);
        $semCarga = array_filter($series, fn ($s) => $s['load_kg'] === null);

        if ($comCarga && $antes['load'] !== null) {
            $carga = max(array_column($comCarga, 'load_kg'));
            if ($carga > $antes['load']) {
                return ['type' => RecordType::Load, 'value' => $carga, 'previous' => $antes['load']];
            }

            $e1rms = array_map(fn ($s) => $s['load_kg'] * (1 + $s['reps'] / 30),
                array_filter($comCarga, fn ($s) => $s['reps'] >= 1 && $s['reps'] <= 12));
            // margem de 0,05 kg: arredondamento não vira "recorde"
            if ($e1rms && $antes['e1rm'] !== null && max($e1rms) > $antes['e1rm'] + 0.05) {
                return ['type' => RecordType::E1rm, 'value' => round(max($e1rms), 1), 'previous' => round($antes['e1rm'], 1)];
            }
        }

        if ($semCarga && $antes['bodyweight_reps'] !== null) {
            $reps = max(array_column($semCarga, 'reps'));
            if ($reps > $antes['bodyweight_reps']) {
                return ['type' => RecordType::Reps, 'value' => $reps, 'previous' => $antes['bodyweight_reps']];
            }
        }

        return null;
    }

    /** Bateu o topo da faixa em todas as séries? A própria regra de progressão responde. */
    private function readyToProgress(SessionExercise $ex, array $series): ?array
    {
        if (! $series) {
            return null;
        }

        $sugestao = $this->rule->suggest([['date' => '', 'sets' => $series]], $ex->reps, $ex->sets);
        $cargaHoje = ProgressionRule::cargaDeTrabalho($series);

        return $sugestao && $cargaHoje !== null && $sugestao['load_kg'] > $cargaHoje
            ? ['load_kg' => $sugestao['load_kg']]
            : null;
    }

    /**
     * Resumo do treino concluído.
     *
     * @param  array<int, array>  $conquistas  forExercise() de cada exercício, por id
     */
    public function summary(WorkoutSession $session, array $conquistas): array
    {
        $session->loadMissing('exercises.performedSets', 'planDay.plan.days');

        $todas = $session->exercises->flatMap->performedSets;
        $volume = $todas->filter(fn ($s) => $s->load_kg !== null)->sum(fn ($s) => $s->load_kg * $s->reps);

        $recordes = $session->exercises
            ->filter(fn ($ex) => $conquistas[$ex->id]['record'] ?? null)
            ->map(fn ($ex) => ['exercise' => $ex->name, ...$conquistas[$ex->id]['record']])
            ->values()
            ->all();

        return [
            'volume_kg' => round($volume, 1),
            'sets' => $todas->count(),
            'reps' => (int) $todas->sum('reps'),
            'records' => $recordes,
            'volume_vs_previous_pct' => $this->volumeChange($session, $volume),
            'week_streak' => $this->weekStreak($session),
        ];
    }

    /** Variação do volume contra o mesmo dia do plano no treino anterior. null se não há com o que comparar. */
    private function volumeChange(WorkoutSession $session, float $volume): ?int
    {
        if (! $session->plan_day_id) {
            return null;
        }

        $anterior = DB::table('workout_sessions as ws')
            ->join('session_exercises as se', 'se.workout_session_id', '=', 'ws.id')
            ->join('session_sets as ss', 'ss.session_exercise_id', '=', 'se.id')
            ->where('ws.plan_day_id', $session->plan_day_id)
            ->where('ws.date', '<', $session->date)
            ->whereNotNull('ss.load_kg')
            ->groupBy('ws.id', 'ws.date')
            ->orderByDesc('ws.date')
            ->selectRaw('SUM(ss.load_kg * ss.reps) as volume')
            ->value('volume');

        return $anterior > 0 ? (int) round(($volume / $anterior - 1) * 100) : null;
    }

    /**
     * Semanas seguidas cumprindo o plano: semanas (segunda a domingo) com pelo menos
     * tantos treinos quanto os dias do plano.
     *
     * Conta por SEMANA, não por dia: os dias de descanso fazem parte do plano e não
     * podem quebrar a sequência. A semana atual só entra quando já está cumprida —
     * na quarta-feira, a semana ainda em andamento não "quebra" nada.
     */
    public function weekStreak(WorkoutSession $session): int
    {
        $meta = $session->planDay?->plan?->days->count();
        if (! $meta) {
            return 0;
        }

        // Treino que conta = sessão com pelo menos um exercício feito ou uma série registrada.
        $datas = DB::table('workout_sessions as ws')
            ->where('ws.user_id', $session->user_id) // só os treinos DESTE usuário
            ->where('ws.date', '<=', $session->date)
            ->whereExists(fn ($q) => $q->from('session_exercises as se')
                ->whereColumn('se.workout_session_id', 'ws.id')
                ->where(fn ($q) => $q->where('se.done', true)
                    ->orWhereExists(fn ($q) => $q->from('session_sets as ss')->whereColumn('ss.session_exercise_id', 'se.id'))))
            ->pluck('ws.date');

        $porSemana = $datas->countBy(fn ($d) => Carbon::parse($d)->startOfWeek(Carbon::MONDAY)->toDateString());

        $semana = Carbon::parse($session->date)->startOfWeek(Carbon::MONDAY);
        if (($porSemana[$semana->toDateString()] ?? 0) < $meta) {
            $semana->subWeek();
        }

        $seguidas = 0;
        while (($porSemana[$semana->toDateString()] ?? 0) >= $meta) {
            $seguidas++;
            $semana->subWeek();
        }

        return $seguidas;
    }
}
