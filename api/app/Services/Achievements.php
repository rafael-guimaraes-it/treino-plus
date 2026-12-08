<?php

namespace App\Services;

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
            ->selectRaw('MAX(session_sets.load_kg) as carga')
            // 1RM estimado (Epley) só com 1 a 12 reps, como na tela de progresso
            ->selectRaw('MAX(CASE WHEN session_sets.reps BETWEEN 1 AND 12 THEN session_sets.load_kg * (1 + session_sets.reps / 30.0) END) as e1rm')
            ->selectRaw('MAX(CASE WHEN session_sets.load_kg IS NULL THEN session_sets.reps END) as reps_sem_carga')
            ->get();

        $resultado = [];
        foreach ($linhas as $l) {
            $resultado[$porExercicioDoPlano[$l->plan_exercise_id]->id] = [
                'carga' => $l->carga === null ? null : (float) $l->carga,
                'e1rm' => $l->e1rm === null ? null : (float) $l->e1rm,
                'reps_sem_carga' => $l->reps_sem_carga === null ? null : (int) $l->reps_sem_carga,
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
            'serie' => $s->set_number, 'carga_kg' => $s->load_kg, 'reps' => $s->reps,
        ])->all();

        return [
            'recorde' => $antes ? $this->record($series, $antes) : null,
            'pronto_pra_subir' => $this->readyToProgress($ex, $series),
        ];
    }

    /** Recorde: maior carga; senão, maior 1RM estimado (mais reps com a mesma carga); sem carga, mais reps numa série. */
    private function record(array $series, array $antes): ?array
    {
        $comCarga = array_filter($series, fn ($s) => $s['carga_kg'] !== null);
        $semCarga = array_filter($series, fn ($s) => $s['carga_kg'] === null);

        if ($comCarga && $antes['carga'] !== null) {
            $carga = max(array_column($comCarga, 'carga_kg'));
            if ($carga > $antes['carga']) {
                return ['tipo' => 'carga', 'valor' => $carga, 'anterior' => $antes['carga']];
            }

            $e1rms = array_map(fn ($s) => $s['carga_kg'] * (1 + $s['reps'] / 30),
                array_filter($comCarga, fn ($s) => $s['reps'] >= 1 && $s['reps'] <= 12));
            // margem de 0,05 kg: arredondamento não vira "recorde"
            if ($e1rms && $antes['e1rm'] !== null && max($e1rms) > $antes['e1rm'] + 0.05) {
                return ['tipo' => '1rm', 'valor' => round(max($e1rms), 1), 'anterior' => round($antes['e1rm'], 1)];
            }
        }

        if ($semCarga && $antes['reps_sem_carga'] !== null) {
            $reps = max(array_column($semCarga, 'reps'));
            if ($reps > $antes['reps_sem_carga']) {
                return ['tipo' => 'reps', 'valor' => $reps, 'anterior' => $antes['reps_sem_carga']];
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

        $sugestao = $this->rule->suggest([['data' => '', 'series' => $series]], $ex->reps, $ex->sets);
        $cargaHoje = ProgressionRule::cargaDeTrabalho($series);

        return $sugestao && $cargaHoje !== null && $sugestao['carga_kg'] > $cargaHoje
            ? ['carga_kg' => $sugestao['carga_kg']]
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
            ->filter(fn ($ex) => $conquistas[$ex->id]['recorde'] ?? null)
            ->map(fn ($ex) => ['exercicio' => $ex->name, ...$conquistas[$ex->id]['recorde']])
            ->values()
            ->all();

        return [
            'volume_kg' => round($volume, 1),
            'series' => $todas->count(),
            'reps' => (int) $todas->sum('reps'),
            'recordes' => $recordes,
            'volume_vs_anterior_pct' => $this->volumeChange($session, $volume),
            'semanas_seguidas' => $this->weekStreak($session),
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
