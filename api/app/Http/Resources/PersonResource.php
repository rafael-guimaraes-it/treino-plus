<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Alguém que aparece num plano: dono, quem montou, quem editou, quem está editando agora.
 * Sem e-mail: num plano basta saber quem é e se é você.
 */
class PersonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'is_me' => $request->user()?->id === $this->id,
        ];
    }
}
