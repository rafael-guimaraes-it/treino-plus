<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Auth\Access\Response;

/**
 * Quem pode o quê num plano. Hoje: só o dono. (Etapa 3: o personal do aluno também.)
 *
 * Nega com 404, não 403: um 403 confirmaria que o plano 6 EXISTE e é de outra
 * pessoa. Para quem está tentando ids na URL, "não existe" não entrega nada.
 */
class WorkoutPlanPolicy
{
    public function view(User $user, WorkoutPlan $plan): Response
    {
        return $this->dono($user, $plan);
    }

    public function update(User $user, WorkoutPlan $plan): Response
    {
        return $this->dono($user, $plan);
    }

    public function delete(User $user, WorkoutPlan $plan): Response
    {
        return $this->dono($user, $plan);
    }

    private function dono(User $user, WorkoutPlan $plan): Response
    {
        return $plan->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
