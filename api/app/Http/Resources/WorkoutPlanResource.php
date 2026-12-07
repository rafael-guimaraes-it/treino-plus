<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Traduz o model (colunas em inglês) para o contrato JSON que o front já usa
 * (chaves em português, iguais às que a IA devolve). Assim o banco e a API
 * evoluem separados: renomear uma coluna não quebra o React.
 */
class WorkoutPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->title,
            'ativo' => $this->is_active,
            'goal' => $this->goal,
            'level' => $this->level,
            'equipment' => $this->equipment,
            'criado_em' => $this->created_at?->toIso8601String(),
            'dias' => $this->whenLoaded('days', fn () => $this->days->map(fn ($day) => [
                'id' => $day->id, // necessário para iniciar uma sessão desse dia
                'dia_semana' => $day->weekday,
                'nome' => $day->name,
                'foco' => $day->focus,
                'exercicios' => $day->relationLoaded('exercises')
                    ? $day->exercises->map(fn ($ex) => [
                        'id' => $ex->id,
                        'nome' => $ex->name,
                        'series' => $ex->sets,
                        'repeticoes' => $ex->reps,
                        'descanso' => $ex->rest,
                    ])
                    : [],
            ])),
        ];
    }
}
