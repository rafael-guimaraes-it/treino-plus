<?php

namespace App\Http\Controllers;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiInvalidResponse;
use App\Exceptions\PlanVersionConflict;
use App\Http\Requests\ReviewPlanRequest;
use App\Http\Requests\StorePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\WorkoutPlan;
use App\Services\GeminiService;
use App\Services\PlanEditor;
use App\Services\PlanReviewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class PlanController extends Controller
{
    private const DIAS_SEMANA = [
        1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta',
        5 => 'sexta', 6 => 'sábado', 7 => 'domingo',
    ];

    /**
     * Gera um plano com a IA. NÃO grava nada: quem decide salvar é o usuário.
     */
    public function generate(Request $request, GeminiService $gemini): JsonResponse
    {
        // 1) Valida a entrada. "weekdays" substitui o antigo days_per_week:
        //    a quantidade de dias passa a ser derivada dos dias escolhidos.
        $data = $request->validate([
            ...StorePlanRequest::paramRules(),
            'weekdays' => 'required|array|min:1|max:7',
            'weekdays.*' => 'required|integer|between:1,7|distinct',
        ]);

        $weekdays = collect($data['weekdays'])->map(fn ($d) => (int) $d)->sort()->values()->all();

        // 2) Chama a IA. Sem try/catch aqui: se falhar, a AiException sobe e ela mesma vira
        //    a resposta (render) e o log (report), com a mensagem do motivo certo
        //    (cota, IA fora do ar, configuração). O detalhe técnico fica só no log.
        $plan = $gemini->generateJson($this->buildPrompt($data, $weekdays));

        // 3) Valida a SAÍDA da IA antes de entregar ao front.
        $plan = $this->normalize($plan);
        $validator = Validator::make($plan, StorePlanRequest::planStructureRules());

        if ($validator->fails() || count($plan['days']) !== count($weekdays)) {
            throw new AiInvalidResponse('Plano fora do formato: '.json_encode([
                'erros' => $validator->errors()->all(),
                'plan' => $plan,
            ], JSON_UNESCAPED_UNICODE));
        }

        // 4) Associa cada dia de treino a um dia da semana, em ordem (Dia A → 1º dia escolhido).
        //    Isso é feito no código, não pela IA: é regra determinística, não precisa de "criatividade".
        foreach ($plan['days'] as $i => &$dia) {
            $dia['weekday'] = $weekdays[$i];
        }
        unset($dia);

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
                'error' => $e->userMessage().' Você pode salvar mesmo assim.',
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

    /**
     * Pequenas correções de tipo na saída da IA (ex.: "repeticoes": 10 em vez de "10").
     * Barato de consertar aqui — e evita gastar cota gerando de novo por causa de um tipo.
     */
    private function normalize(array $plan): array
    {
        foreach ($plan['days'] ?? [] as $i => $dia) {
            foreach ($dia['exercises'] ?? [] as $j => $ex) {
                foreach (['reps', 'rest'] as $campo) {
                    if (isset($ex[$campo]) && is_numeric($ex[$campo])) {
                        $plan['days'][$i]['exercises'][$j][$campo] = (string) $ex[$campo];
                    }
                }
            }
        }

        return $plan;
    }

    private function buildPrompt(array $data, array $weekdays): string
    {
        $dias = count($weekdays);
        $nomes = implode(', ', array_map(fn ($d) => self::DIAS_SEMANA[$d], $weekdays));
        // Para a IA vai o texto ("Hipertrofia (ganhar massa)"), não o código ("hypertrophy").
        $objetivo = Goal::from($data['goal'])->label();
        $nivel = Level::from($data['level'])->label();
        $equipamento = Equipment::from($data['equipment'])->label();

        return <<<PROMPT
        Você é um personal trainer experiente. Monte um plano de treino semanal.

        Parâmetros do aluno:
        - Objetivo: {$objetivo}
        - Nível: {$nivel}
        - Equipamento disponível: {$equipamento}
        - Dias de treino, em ordem: {$nomes} ({$dias} dias)

        Responda SOMENTE com um JSON válido, exatamente neste formato:
        {
          "title": "título curto do plano",
          "days": [
            {
              "name": "ex: Dia A - Peito e Tríceps",
              "focus": "grupo(s) muscular(es) do dia",
              "exercises": [
                { "name": "nome do exercício", "sets": 4, "reps": "8-12", "rest": "60s" }
              ]
            }
          ]
        }

        Regras:
        - Gere exatamente {$dias} dias de treino, na mesma ordem dos dias da semana informados.
        - Considere a recuperação muscular: em dias da semana consecutivos, evite treinar
          o mesmo grupo muscular principal.
        - Use apenas exercícios compatíveis com o equipamento informado.
        - "sets" deve ser um número; "reps" e "rest" são textos.
        PROMPT;
    }
}
