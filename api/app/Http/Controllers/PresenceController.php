<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkoutPlanResource;
use App\Models\PlanPresence;
use App\Models\WorkoutPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Fulano está editando este plano agora."
 *
 * O editor chama heartbeat a cada ~20 s enquanto está aberto; cada chamada vale 60 s.
 * Se a aba fecha ou o celular dorme, as chamadas param e o aviso some em até 1 minuto.
 * Não é trava: ninguém é impedido de editar (a proteção contra sobrescrever é o 409).
 * Consulta periódica em vez de WebSocket: um servidor a menos para manter, e para
 * este aviso alguns segundos de atraso não fazem diferença.
 */
class PresenceController extends Controller
{
    private const VALIDADE_SEGUNDOS = 60;

    public function heartbeat(Request $request, WorkoutPlan $plan): JsonResponse
    {
        PlanPresence::updateOrCreate(
            ['workout_plan_id' => $plan->id, 'user_id' => $request->user()->id],
            ['until' => now()->addSeconds(self::VALIDADE_SEGUNDOS)],
        );

        // Faxina barata: apaga presenças vencidas deste plano.
        PlanPresence::where('workout_plan_id', $plan->id)->where('until', '<=', now())->delete();

        $plan->load('activeEditors.user');

        return response()->json([
            'editando_agora' => (new WorkoutPlanResource($plan))->toArray($request)['editando_agora'],
            'versao' => $plan->version, // se mudou, alguém salvou: o editor avisa antes do 409
        ]);
    }

    /** Fechou o editor: some o aviso na hora (sem esperar expirar). */
    public function leave(Request $request, WorkoutPlan $plan): Response
    {
        PlanPresence::where('workout_plan_id', $plan->id)->where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }
}
