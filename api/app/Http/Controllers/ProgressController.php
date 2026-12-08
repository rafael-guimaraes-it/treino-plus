<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProgressResource;
use App\Services\TrainingHistory;
use Illuminate\Http\Request;

class ProgressController extends Controller
{
    /**
     * Evolução dos exercícios do plano em uso.
     * Sem plano ativo, responde 200 com plano null (não é erro: o front mostra
     * "escolha um plano"), em vez de um 404 que o front teria que tratar como falha.
     */
    public function index(Request $request, TrainingHistory $history): ProgressResource
    {
        $plan = $request->user()->plans()->where('is_active', true)->first();

        return new ProgressResource($plan, $plan ? $history->progressFor($plan) : []);
    }
}
