<?php

namespace App\Http\Controllers;

use App\Http\Resources\SessionExerciseResource;
use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Services\Achievements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * As séries registradas de um exercício (carga × reps).
 * Separado do SessionController: cada controller cuida de um recurso da URL
 * (/sessions/{s} ali; /sessions/{s}/exercises/{e}/sets/{n} aqui).
 */
class SetController extends Controller
{
    public function __construct(private Achievements $achievements) {}

    /**
     * Registra (ou corrige) uma série: PUT /sessions/{s}/exercises/{e}/sets/{numero}.
     *
     * PUT e não POST porque é idempotente: o número da série está na URL, então
     * mandar de novo a mesma requisição (wifi ruim da academia, clique duplo)
     * atualiza a mesma série em vez de criar uma duplicada.
     */
    public function update(Request $request, WorkoutSession $session, SessionExercise $exercise, int $number): SessionExerciseResource
    {
        $data = $request->validate([
            // null = peso do corpo. Até 999,99 kg cabe no decimal(6,2) da coluna.
            'load_kg' => 'present|nullable|numeric|min:0|max:999.99',
            'reps' => 'required|integer|min:0|max:999',
        ]);

        abort_if($number < 1 || $number > 30, 404);

        DB::transaction(function () use ($exercise, $number, $data) {
            $exercise->performedSets()->updateOrCreate(
                ['set_number' => $number],
                ['load_kg' => $data['load_kg'], 'reps' => $data['reps']],
            );
            $exercise->markDoneIfAllSetsLogged();
        });

        return SessionExerciseResource::fresh($session, $exercise, $this->achievements);
    }

    /** Apaga uma série registrada por engano. */
    public function destroy(WorkoutSession $session, SessionExercise $exercise, int $number): SessionExerciseResource
    {
        DB::transaction(function () use ($exercise, $number) {
            $exercise->performedSets()->where('set_number', $number)->delete();
            $exercise->unmarkDoneIfSetsMissing();
        });

        return SessionExerciseResource::fresh($session, $exercise, $this->achievements);
    }
}
