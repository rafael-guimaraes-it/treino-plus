<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A página de um aluno, vista pelo personal: dados, planos e últimos treinos. */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'plans' => WorkoutPlanResource::collection($this->whenLoaded('plans')),
            'recent_sessions' => $this->whenLoaded('sessions', fn () => $this->sessions->map(fn ($s) => [
                'id' => $s->id,
                'date' => $s->date,
                'day_name' => $s->day_name,
                'done_count' => $s->done_count,
                'exercise_count' => $s->exercises_count,
            ])),
        ];
    }
}
