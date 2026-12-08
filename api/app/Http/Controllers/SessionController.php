<?php

namespace App\Http\Controllers;

use App\Http\Resources\SessionExerciseResource;
use App\Http\Resources\WorkoutSessionResource;
use App\Models\PlanDay;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Services\Achievements;
use App\Services\LoadSuggester;
use App\Services\TrainingHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    // Carregadas de uma vez (eager loading): sem isso, cada exercício faria
    // consultas a mais para buscar o descanso e as séries (problema N+1).
    private const RELACOES = ['planDay', 'exercises.planExercise', 'exercises.performedSets'];

    public function __construct(
        private TrainingHistory $history,
        private Achievements $achievements,
    ) {}

    /**
     * Começa (ou retoma) o treino de um dia do plano numa data.
     *
     * Idempotente: chamar de novo para o mesmo dia + data devolve a MESMA sessão,
     * com os checks já marcados. Assim "Treinar hoje" serve também para continuar
     * um treino depois que a página recarregou.
     *
     * A data vem do front, e não de now() no servidor: o servidor roda em UTC,
     * e às 22h em São Paulo já é "amanhã" em UTC. Quem sabe que dia é hoje
     * é o usuário.
     */
    public function start(Request $request, PlanDay $day): JsonResponse
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
        ]);

        $session = DB::transaction(function () use ($day, $data, $request) {
            $session = WorkoutSession::firstOrCreate(
                ['plan_day_id' => $day->id, 'date' => $data['date']],
                ['day_name' => $day->name, 'user_id' => $request->user()->id],
            );

            // Só na criação: copia os exercícios do plano para a sessão (snapshot).
            if ($session->wasRecentlyCreated) {
                foreach ($day->exercises as $ex) {
                    $session->exercises()->create([
                        'plan_exercise_id' => $ex->id,
                        'position' => $ex->position,
                        'name' => $ex->name,
                        'sets' => $ex->sets,
                        'reps' => $ex->reps,
                    ]);
                }
            }

            return $session;
        });

        return $this->sessionResource($session)
            ->response()
            ->setStatusCode($session->wasRecentlyCreated ? 201 : 200);
    }

    public function show(WorkoutSession $session): WorkoutSessionResource
    {
        return $this->sessionResource($session);
    }

    /**
     * Marca/desmarca um exercício como feito.
     * A rota usa scopeBindings(): o exercício PRECISA pertencer à sessão da URL,
     * senão é 404 — não dá para marcar exercício de outra sessão trocando o id.
     */
    public function updateExercise(Request $request, WorkoutSession $session, SessionExercise $exercise): SessionExerciseResource
    {
        $data = $request->validate([
            'done' => 'required|boolean',
        ]);

        $exercise->update([
            'done' => $data['done'],
            'done_at' => $data['done'] ? now() : null,
        ]);

        // O exercício inteiro, no mesmo formato das séries: o front só tem um jeito de ler a resposta.
        return SessionExerciseResource::fresh($session, $exercise, $this->achievements);
    }

    /**
     * Sugere a carga de cada exercício (regra + IA). Sob demanda, e uma vez por sessão:
     * se já existe sugestão, devolve a gravada sem chamar a IA — a não ser com regenerate=true.
     */
    public function suggest(Request $request, WorkoutSession $session, LoadSuggester $suggester): JsonResponse
    {
        $request->validate(['regenerate' => 'sometimes|boolean']);

        $jaSugerido = $session->exercises()->whereNotNull('suggestion_source')->exists();

        if (! $jaSugerido || $request->boolean('regenerate')) {
            $suggester->suggestFor($session);
        }

        return $this->sessionResource($session->refresh())->response();
    }

    private function sessionResource(WorkoutSession $session): WorkoutSessionResource
    {
        $session->load(self::RELACOES);

        $antes = $this->achievements->bestsBefore($session);
        $conquistas = $session->exercises
            ->mapWithKeys(fn ($ex) => [$ex->id => $this->achievements->forExercise($ex, $antes[$ex->id] ?? null)])
            ->all();

        // Resumo só quando o treino está concluído (todos os exercícios feitos).
        $concluido = $session->exercises->isNotEmpty() && $session->exercises->every('done');

        return new WorkoutSessionResource(
            $session,
            $this->history->lastSetsBefore($session),
            $conquistas,
            $concluido ? $this->achievements->summary($session, $conquistas) : null,
        );
    }
}
