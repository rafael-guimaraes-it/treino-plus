<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/** O personal só acompanha quem entrou com o código dele. Nega com 404. */
class UserPolicy
{
    public function manage(User $personal, User $aluno): Response
    {
        return $personal->isPersonalOf($aluno) ? Response::allow() : Response::denyAsNotFound();
    }
}
