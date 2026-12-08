<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlanRequest;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\User;
use App\Services\PlanEditor;
use App\Services\TrainingHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Telas do personal. Toda rota com {aluno} passa pela UserPolicy::manage (só alunos dele). */
class AlunoController extends Controller
{
    /** Lista de alunos, com o plano em uso e a atividade recente de cada um. */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isApprovedPersonal(), 404); // pendente ou recusado: sem alunos

        $alunos = $request->user()->alunos()
            ->with(['plans' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get();

        // Último treino e treinos nos últimos 7 dias, para todos os alunos numa consulta só.
        $atividade = DB::table('workout_sessions as ws')
            ->whereIn('ws.user_id', $alunos->pluck('id'))
            ->whereExists(fn ($q) => $q->from('session_exercises as se')->whereColumn('se.workout_session_id', 'ws.id')->where('se.done', true))
            ->groupBy('ws.user_id')
            ->select('ws.user_id')
            ->selectRaw('MAX(ws.date) as ultimo')
            ->selectRaw('SUM(CASE WHEN ws.date >= ? THEN 1 ELSE 0 END) as semana', [now()->subDays(7)->toDateString()])
            ->get()
            ->keyBy('user_id');

        return response()->json(['data' => $alunos->map(fn ($a) => [
            'id' => $a->id,
            'name' => $a->name,
            'email' => $a->email,
            'active_plan' => $a->plans->first() ? ['id' => $a->plans->first()->id, 'title' => $a->plans->first()->title] : null,
            'last_workout_date' => $atividade[$a->id]->ultimo ?? null,
            'workouts_last_7_days' => (int) ($atividade[$a->id]->semana ?? 0),
        ])]);
    }

    /** Um aluno: planos e últimos treinos. */
    public function show(Request $request, User $aluno): JsonResponse
    {
        $planos = $aluno->plans()->with(['days', 'creator'])->latest()->get();

        $treinos = $aluno->sessions()
            ->withCount(['exercises', 'exercises as feitos_count' => fn ($q) => $q->where('done', true)])
            ->orderByDesc('date')
            ->limit(10)
            ->get();

        return response()->json([
            'student' => ['id' => $aluno->id, 'name' => $aluno->name, 'email' => $aluno->email],
            'plans' => WorkoutPlanResource::collection($planos)->resolve($request),
            'sessions' => $treinos->map(fn ($s) => [
                'id' => $s->id,
                'date' => $s->date,
                'day_name' => $s->day_name,
                'done_count' => $s->feitos_count,
                'exercise_count' => $s->exercises_count,
            ]),
        ]);
    }

    /** O personal monta um plano para o aluno (gerado pela IA no /plan/generate e revisado). */
    public function storePlan(StorePlanRequest $request, User $aluno, PlanEditor $editor): JsonResponse
    {
        $plan = $editor->create($aluno, $request->user(), $request->validated());

        return (new WorkoutPlanResource($plan->load(WorkoutPlanResource::RELACOES)))
            ->response()
            ->setStatusCode(201);
    }

    /** Progresso do aluno no plano em uso (a mesma tela de progresso, vista pelo personal). */
    public function progress(User $aluno, TrainingHistory $history): JsonResponse
    {
        $plan = $aluno->plans()->where('is_active', true)->first();

        return response()->json([
            'plan' => $plan ? ['id' => $plan->id, 'title' => $plan->title] : null,
            'exercises' => $plan ? $history->progressFor($plan) : [],
        ]);
    }
}
