<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkoutSessionResource extends JsonResource
{
    /**
     * @param  array<int, array>  $ultimosTreinos  séries do último treino, por id de session_exercise
     * @param  array<int, array>  $conquistas  recorde / pronto_pra_subir, por id de session_exercise
     * @param  array|null  $resumo  só quando o treino está concluído
     */
    public function __construct(
        $resource,
        private array $ultimosTreinos = [],
        private array $conquistas = [],
        private ?array $resumo = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan_day_id' => $this->plan_day_id,
            // Para o link "voltar ao plano". null se o plano foi excluído.
            'plano_id' => $this->planDay?->workout_plan_id,
            'dia_nome' => $this->day_name,
            'data_sessao' => $this->date, // "data" não pode: o Laravel usa "data" como embrulho da resposta
            'exercicios' => $this->whenLoaded('exercises', fn () => $this->exercises->map(
                fn ($ex) => (new SessionExerciseResource($ex))
                    ->comUltimoTreino($this->ultimosTreinos[$ex->id] ?? null)
                    ->comConquistas($this->conquistas[$ex->id] ?? [])
            )),
            'resumo' => $this->resumo,
        ];
    }
}
