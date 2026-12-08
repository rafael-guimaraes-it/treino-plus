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
            'nome' => $a->name,
            'email' => $a->email,
            'plano_ativo' => $a->plans->first() ? ['id' => $a->plans->first()->id, 'titulo' => $a->plans->first()->title] : null,
            'ultimo_treino' => $atividade[$a->id]->ultimo ?? null,
            'treinos_7_dias' => (int) ($atividade[$a->id]->semana ?? 0),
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
            'aluno' => ['id' => $aluno->id, 'nome' => $aluno->name, 'email' => $aluno->email],
            'planos' => WorkoutPlanResource::collection($planos)->resolve($request),
            'treinos' => $treinos->map(fn ($s) => [
                'id' => $s->id,
                'data' => $s->date,
                'dia_nome' => $s->day_name,
                'feitos' => $s->feitos_count,
                'total' => $s->exercises_count,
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
            'plano' => $plan ? ['id' => $plan->id, 'titulo' => $plan->title] : null,
            'exercicios' => $plan ? $history->progressFor($plan) : [],
        ]);
    }
}
