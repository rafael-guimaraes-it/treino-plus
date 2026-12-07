<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkoutSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan_day_id' => $this->plan_day_id,
            // Para o link "voltar ao plano". null se o plano foi excluído.
            'plano_id' => $this->planDay?->workout_plan_id,
            'dia_nome' => $this->day_name,
            'data_sessao' => $this->date, // "data" não pode: o Laravel usa "data" como embrulho da resposta
            'exercicios' => $this->whenLoaded('exercises', fn () => $this->exercises->map(fn ($ex) => [
                'id' => $ex->id,
                'nome' => $ex->name,
                'series' => $ex->sets,
                'repeticoes' => $ex->reps,
                // Descanso não entra no snapshot (não importa pro histórico): vem do plano, se ele ainda existir.
                'descanso' => $ex->planExercise?->rest,
                'feito' => $ex->done,
            ])),
        ];
    }
}
