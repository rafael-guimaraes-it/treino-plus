<?php

namespace App\Http\Resources;

use App\Models\WorkoutPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Evolução dos exercícios do plano em uso. Sem plano ativo, plan vem null e a lista vazia:
 * não é erro (o front mostra "escolha um plano"), então a resposta é 200, não 404.
 */
class ProgressResource extends JsonResource
{
    /** @param  array  $exercises  os pontos de cada exercício (TrainingHistory::progressFor) */
    public function __construct(?WorkoutPlan $plan, private array $exercises)
    {
        parent::__construct($plan);
    }

    public function toArray(Request $request): array
    {
        return [
            'plan' => $this->resource ? ['id' => $this->resource->id, 'title' => $this->resource->title] : null,
            'exercises' => $this->exercises,
        ];
    }
}
