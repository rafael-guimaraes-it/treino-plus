<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutSession;
use Illuminate\Auth\Access\Response;

/**
 * Sessão de treino:
 *  - ver: o dono e o personal dele (o personal acompanha o histórico);
 *  - registrar séries, marcar, pedir sugestão: só o dono — quem treina é o aluno.
 * Nega com 404 (ver WorkoutPlanPolicy).
 */
class WorkoutSessionPolicy
{
    public function view(User $user, WorkoutSession $session): Response
    {
        if ($session->user_id === $user->id) {
            return Response::allow();
        }

        return $session->loadMissing('user')->user && $user->isPersonalOf($session->user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, WorkoutSession $session): Response
    {
        return $session->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
