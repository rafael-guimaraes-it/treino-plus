<?php

namespace App\Http\Controllers;

use App\Models\WorkoutPlan;
use App\Services\TrainingHistory;
use Illuminate\Http\JsonResponse;

class ProgressController extends Controller
{
    /**
     * Evolução dos exercícios do plano em uso.
     * Sem plano ativo, responde 200 com plano null (não é erro: o front mostra
     * "escolha um plano"), em vez de um 404 que o front teria que tratar como falha.
     */
    public function index(TrainingHistory $history): JsonResponse
    {
        $plan = WorkoutPlan::where('is_active', true)->first();

        return response()->json([
            'plano' => $plan ? ['id' => $plan->id, 'titulo' => $plan->title] : null,
            'exercicios' => $plan ? $history->progressFor($plan) : [],
        ]);
    }
}
