<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Quem está logado: o que o front sabe da própria conta (/me, login, cadastro, vínculo). */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            // Personal: situação do cadastro e o código que ele passa aos alunos (só se aprovado).
            'trainer_status' => $this->isPersonal() ? $this->personal_status : null,
            'invite_code' => $this->isApprovedPersonal() ? $this->invite_code : null,
            // Aluno: quem é o personal dele. Só id e nome: o e-mail do personal não é dele.
            'trainer' => $this->personal
                ? ['id' => $this->personal->id, 'name' => $this->personal->name]
                : null,
        ];
    }
}
