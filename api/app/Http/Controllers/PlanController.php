<?php

namespace App\Http\Controllers;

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
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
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

        // 2) Chama a IA. O erro detalhado vai pro log; o cliente recebe mensagem genérica
        //    (o corpo cru da resposta do Gemini não é algo para expor no navegador).
        try {
            $plan = $gemini->generateJson($this->buildPrompt($data, $weekdays));
        } catch (\Throwable $e) {
            Log::error('Falha ao gerar plano com o Gemini', ['erro' => $e->getMessage()]);

            return response()->json(['error' => 'Não foi possível gerar o treino agora. Tente novamente.'], 502);
        }

        // 3) Valida a SAÍDA da IA antes de entregar ao front.
        $plan = $this->normalize($plan);
        $validator = Validator::make($plan, StorePlanRequest::planStructureRules());

        if ($validator->fails() || count($plan['dias']) !== count($weekdays)) {
            Log::warning('Gemini devolveu plano fora do formato', [
                'erros' => $validator->errors()->all(),
                'plano' => $plan,
            ]);

            return response()->json(['error' => 'A IA devolveu um treino em formato inesperado. Tente gerar de novo.'], 502);
        }

        // 4) Associa cada dia de treino a um dia da semana, em ordem (Dia A → 1º dia escolhido).
        //    Isso é feito no código, não pela IA: é regra determinística, não precisa de "criatividade".
        foreach ($plan['dias'] as $i => &$dia) {
            $dia['dia_semana'] = $weekdays[$i];
        }
        unset($dia);

        return response()->json($plan);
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
                'plano_atual' => new WorkoutPlanResource($plan->refresh()->load(WorkoutPlanResource::RELACOES)),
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
            return response()->json($reviewer->review($plan, $request->validated()));
        } catch (\Throwable $e) {
            Log::warning('Opinião da IA sobre o plano falhou', ['erro' => $e->getMessage()]);

            return response()->json([
                'error' => 'A IA não conseguiu opinar agora. Você pode salvar mesmo assim.',
            ], 502);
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
        foreach ($plan['dias'] ?? [] as $i => $dia) {
            foreach ($dia['exercicios'] ?? [] as $j => $ex) {
                foreach (['repeticoes', 'descanso'] as $campo) {
                    if (isset($ex[$campo]) && is_numeric($ex[$campo])) {
                        $plan['dias'][$i]['exercicios'][$j][$campo] = (string) $ex[$campo];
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

        return <<<PROMPT
        Você é um personal trainer experiente. Monte um plano de treino semanal.

        Parâmetros do aluno:
        - Objetivo: {$data['goal']}
        - Nível: {$data['level']}
        - Equipamento disponível: {$data['equipment']}
        - Dias de treino, em ordem: {$nomes} ({$dias} dias)

        Responda SOMENTE com um JSON válido, exatamente neste formato:
        {
          "titulo": "título curto do plano",
          "dias": [
            {
              "nome": "ex: Dia A - Peito e Tríceps",
              "foco": "grupo(s) muscular(es) do dia",
              "exercicios": [
                { "nome": "nome do exercício", "series": 4, "repeticoes": "8-12", "descanso": "60s" }
              ]
            }
          ]
        }

        Regras:
        - Gere exatamente {$dias} dias de treino, na mesma ordem dos dias da semana informados.
        - Considere a recuperação muscular: em dias da semana consecutivos, evite treinar
          o mesmo grupo muscular principal.
        - Use apenas exercícios compatíveis com o equipamento informado.
        - "series" deve ser um número; "repeticoes" e "descanso" são textos.
        PROMPT;
    }
}
