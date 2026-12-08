<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Um aluno na lista do personal. Os números de atividade vêm calculados na própria
 * consulta (withMax / withCount no controller), não em um loop: uma consulta para a lista toda.
 */
class StudentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ativo = $this->plans->first(); // a consulta carrega só o plano ativo

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'active_plan' => $ativo ? ['id' => $ativo->id, 'title' => $ativo->title] : null,
            'last_workout_date' => $this->last_workout_date,
            'workouts_last_7_days' => (int) $this->workouts_last_7_days,
        ];
    }
}
