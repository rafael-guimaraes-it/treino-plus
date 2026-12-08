<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Resposta do heartbeat do editor: quem mais está editando e a versão atual do plano. */
class PlanPresenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'editing_now' => WorkoutPlanResource::editorsExceptMe($this->resource, $request),
            'version' => $this->version, // se mudou, alguém salvou: o editor avisa antes do 409
        ];
    }
}
