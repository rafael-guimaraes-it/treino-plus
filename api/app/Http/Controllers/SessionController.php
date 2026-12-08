<?php

namespace App\Http\Controllers;

use App\Http\Resources\SessionExerciseResource;
use App\Http\Resources\WorkoutSessionResource;
use App\Models\PlanDay;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Services\TrainingHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    // Carregadas de uma vez (eager loading): sem isso, cada exercício faria
    // consultas a mais para buscar o descanso e as séries (problema N+1).
    private const RELACOES = ['planDay', 'exercises.planExercise', 'exercises.performedSets'];

    public function __construct(private TrainingHistory $history) {}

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

        $session = DB::transaction(function () use ($day, $data) {
            $session = WorkoutSession::firstOrCreate(
                ['plan_day_id' => $day->id, 'date' => $data['date']],
                ['day_name' => $day->name],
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
    public function updateExercise(Request $request, WorkoutSession $session, SessionExercise $exercise): JsonResponse
    {
        $data = $request->validate([
            'feito' => 'required|boolean',
        ]);

        $exercise->update([
            'done' => $data['feito'],
            'done_at' => $data['feito'] ? now() : null,
        ]);

        return response()->json([
            'id' => $exercise->id,
            'feito' => $exercise->done,
        ]);
    }

    /**
     * Registra (ou corrige) uma série: PUT /sessions/{s}/exercises/{e}/sets/{numero}.
     *
     * PUT e não POST porque é idempotente: o número da série está na URL, então
     * mandar de novo a mesma requisição (wifi ruim da academia, clique duplo)
     * atualiza a mesma série em vez de criar uma duplicada.
     */
    public function saveSet(Request $request, WorkoutSession $session, SessionExercise $exercise, int $number): SessionExerciseResource
    {
        $data = $request->validate([
            // null = peso do corpo. Até 999,99 kg cabe no decimal(6,2) da coluna.
            'carga_kg' => 'present|nullable|numeric|min:0|max:999.99',
            'reps' => 'required|integer|min:0|max:999',
        ]);

        abort_if($number < 1 || $number > 30, 404);

        DB::transaction(function () use ($exercise, $number, $data) {
            $exercise->performedSets()->updateOrCreate(
                ['set_number' => $number],
                ['load_kg' => $data['carga_kg'], 'reps' => $data['reps']],
            );
            $exercise->markDoneIfAllSetsLogged();
        });

        return new SessionExerciseResource($exercise->fresh(['planExercise', 'performedSets']));
    }

    /** Apaga uma série registrada por engano. */
    public function deleteSet(WorkoutSession $session, SessionExercise $exercise, int $number): SessionExerciseResource
    {
        DB::transaction(function () use ($exercise, $number) {
            $exercise->performedSets()->where('set_number', $number)->delete();
            $exercise->unmarkDoneIfSetsMissing();
        });

        return new SessionExerciseResource($exercise->fresh(['planExercise', 'performedSets']));
    }

    private function sessionResource(WorkoutSession $session): WorkoutSessionResource
    {
        $session->load(self::RELACOES);

        return new WorkoutSessionResource($session, $this->history->lastSetsBefore($session));
    }
}
