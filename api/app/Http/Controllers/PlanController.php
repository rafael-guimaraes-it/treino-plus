<?php

namespace App\Http\Controllers;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use App\Exceptions\Ai\AiException;
use App\Exceptions\PlanVersionConflict;
use App\Http\Requests\GeneratePlanRequest;
use App\Http\Requests\ReviewPlanRequest;
use App\Http\Requests\StorePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\WorkoutPlan;
use App\Services\PlanEditor;
use App\Services\PlanGenerator;
use App\Services\PlanReviewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

class PlanController extends Controller
{
    /** Gera um plano com a IA. NÃO grava nada: quem decide salvar é o usuário. */
    public function generate(GeneratePlanRequest $request, PlanGenerator $generator): JsonResponse
    {
        $data = $request->validated();

        // Se a IA falhar, a AiException sobe e ela mesma vira a resposta (render) e o log (report),
        // com a mensagem do motivo certo. O detalhe técnico fica só no log.
        $plan = $generator->generate(
            Goal::from($data['goal']),
            Level::from($data['level']),
            Equipment::from($data['equipment']),
            $data['weekdays'],
        );

        // Ainda não é um model (nada foi gravado), mas sai no mesmo envelope { data } de todo o resto.
        return JsonResource::make($plan)->response();
    }

    /** Lista os planos salvos (sem exercícios, só o resumo). */
    public function index(Request $request)
    {
        // Só os planos de quem está logado: o escopo é a própria relação.
        $plans = $request->user()->plans()->with('days')->latest()->get();

        return WorkoutPlanResource::collection($plans);
    }

    /** Salva um plano. Tudo ou nada: se um exercício falhar, nenhum dia fica gravado pela metade. */
    public function store(StorePlanRequest $request, PlanEditor $editor): JsonResponse
    {
        // O próprio usuário é dono e autor. (O personal cria para o aluno em AlunoController.)
        $plan = $editor->create($request->user(), $request->user(), $request->validated());

        return (new WorkoutPlanResource($plan->load(WorkoutPlanResource::RELACOES)))
            ->response()
            ->setStatusCode(201);
    }

    /** Um plano completo, com dias e exercícios. */
    public function show(WorkoutPlan $plan): WorkoutPlanResource
    {
        return new WorkoutPlanResource($plan->load(WorkoutPlanResource::RELACOES));
    }

    /**
     * Salva a edição do plano. Se outra pessoa (ou outra aba) salvou no meio,
     * responde 409 com o plano como está agora, para o front oferecer as opções.
     */
    public function update(UpdatePlanRequest $request, WorkoutPlan $plan, PlanEditor $editor): JsonResponse
    {
        try {
            $plan = $editor->apply($plan, $request->validated(), $request->user());
        } catch (PlanVersionConflict) {
            return response()->json([
                'message' => 'Este plano foi alterado em outro lugar enquanto você editava.',
                'current_plan' => new WorkoutPlanResource($plan->refresh()->load(WorkoutPlanResource::RELACOES)),
            ], 409);
        }

        return (new WorkoutPlanResource($plan->load(WorkoutPlanResource::RELACOES)))->response();
    }

    /**
     * Opinião da IA sobre o plano editado (ainda não salvo). Não grava nada.
     * Se a IA falhar, a edição continua podendo ser salva: a opinião é só um conselho.
     */
    public function review(ReviewPlanRequest $request, WorkoutPlan $plan, PlanReviewer $reviewer): JsonResponse
    {
        try {
            return JsonResource::make($reviewer->review($plan, $request->validated()))->response();
        } catch (AiException $e) {
            report($e); // registra como qualquer outra falha da IA

            // Aqui o motivo ganha um complemento: a opinião é só conselho, salvar continua liberado.
            return response()->json([
                'message' => $e->userMessage().' Você pode salvar mesmo assim.',
            ], $e->status());
        }
    }

    /** Escolhe qual plano a tela "Hoje" usa. */
    public function activate(WorkoutPlan $plan): WorkoutPlanResource
    {
        $plan->activate();

        return new WorkoutPlanResource($plan->load('days'));
    }

    public function destroy(WorkoutPlan $plan): Response
    {
        $plan->delete(); // dias e exercícios caem junto pelo cascadeOnDelete

        return response()->noContent();
    }
}
