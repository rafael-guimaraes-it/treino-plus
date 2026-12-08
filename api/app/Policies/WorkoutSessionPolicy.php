<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Auth\Access\Response;

/** Sessão de treino: só o dono vê e registra. Nega com 404 (ver WorkoutPlanPolicy). */
class WorkoutSessionPolicy
{
    public function view(User $user, WorkoutSession $session): Response
    {
        return $this->dono($user, $session);
    }

    public function update(User $user, WorkoutSession $session): Response
    {
        return $this->dono($user, $session);
    }

    private function dono(User $user, WorkoutSession $session): Response
    {
        return $session->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
