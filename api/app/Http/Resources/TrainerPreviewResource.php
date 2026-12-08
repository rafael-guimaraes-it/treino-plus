<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O que o aluno vê ao digitar um código de convite, antes de confirmar o vínculo.
 * Só o nome: o código é público (o personal espalha), o e-mail dele não precisa ser.
 */
class TrainerPreviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['name' => $this->name];
    }
}
