<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlanRequest;
use App\Http\Resources\ProgressResource;
use App\Http\Resources\StudentResource;
use App\Http\Resources\StudentSummaryResource;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\User;
use App\Services\PlanEditor;
use App\Services\TrainingHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Telas do personal. Toda rota com {aluno} passa pela UserPolicy::manage (só alunos dele). */
class AlunoController extends Controller
{
    /** Lista de alunos, com o plano em uso e a atividade recente de cada um. */
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->isApprovedPersonal(), 404); // pendente ou recusado: sem alunos

        // Treino que conta = sessão com pelo menos um exercício feito.
        $treinou = fn (Builder $q) => $q->whereHas('exercises', fn ($e) => $e->where('done', true));

        // withMax / withCount viram subconsultas no mesmo SELECT: uma consulta para a lista
        // toda, por maior que ela seja (sem um "último treino" buscado aluno por aluno).
        $alunos = $request->user()->alunos()
            ->with(['plans' => fn ($q) => $q->where('is_active', true)])
            ->withMax(['sessions as last_workout_date' => $treinou], 'date')
            ->withCount(['sessions as workouts_last_7_days' => fn ($q) => $treinou($q)
                ->where('date', '>=', now()->subDays(7)->toDateString())])
            ->orderBy('name')
            ->get();

        return StudentSummaryResource::collection($alunos);
    }

    /** Um aluno: planos e últimos treinos. */
    public function show(User $aluno): StudentResource
    {
        $aluno->load([
            'plans' => fn ($q) => $q->with(['days', 'creator'])->latest(),
            'sessions' => fn ($q) => $q
                ->withCount(['exercises', 'exercises as done_count' => fn ($e) => $e->where('done', true)])
                ->orderByDesc('date')
                ->limit(10),
        ]);

        return new StudentResource($aluno);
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
    public function progress(User $aluno, TrainingHistory $history): ProgressResource
    {
        $plan = $aluno->plans()->where('is_active', true)->first();

        return new ProgressResource($plan, $plan ? $history->progressFor($plan) : []);
    }
}
