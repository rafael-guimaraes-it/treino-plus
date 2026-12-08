<?php

namespace App\Policies;

use App\Models\PlanDay;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Começar o treino de um dia: só o dono do plano. O personal monta e edita o plano,
 * mas não "treina" pelo aluno. Nega com 404 (ver WorkoutPlanPolicy).
 */
class PlanDayPolicy
{
    public function view(User $user, PlanDay $day): Response
    {
        return $day->plan?->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
