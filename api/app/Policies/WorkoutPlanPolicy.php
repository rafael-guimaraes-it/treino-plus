<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Auth\Access\Response;

/**
 * Quem pode o quê num plano:
 *  - o dono (o aluno): tudo;
 *  - o personal do dono: ver, editar e escolher qual plano está em uso — mas não excluir.
 *
 * Nega com 404, não 403: um 403 confirmaria que o plano 6 EXISTE e é de outra
 * pessoa. Para quem está tentando ids na URL, "não existe" não entrega nada.
 */
class WorkoutPlanPolicy
{
    public function view(User $user, WorkoutPlan $plan): Response
    {
        return $this->donoOuPersonal($user, $plan);
    }

    public function update(User $user, WorkoutPlan $plan): Response
    {
        return $this->donoOuPersonal($user, $plan);
    }

    /** Excluir apaga o plano do aluno: decisão só dele. */
    public function delete(User $user, WorkoutPlan $plan): Response
    {
        return $plan->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    private function donoOuPersonal(User $user, WorkoutPlan $plan): Response
    {
        if ($plan->user_id === $user->id) {
            return Response::allow();
        }

        // loadMissing: uma consulta, e só quando quem pede não é o dono.
        return $plan->loadMissing('user')->user && $user->isPersonalOf($plan->user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
