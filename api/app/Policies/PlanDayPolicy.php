<?php

namespace App\Policies;

use App\Models\PlanDay;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Um dia do plano pertence a quem é dono do plano. Nega com 404 (ver WorkoutPlanPolicy). */
class PlanDayPolicy
{
    public function view(User $user, PlanDay $day): Response
    {
        return $day->plan?->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
