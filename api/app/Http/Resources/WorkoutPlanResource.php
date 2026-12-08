<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Traduz o model para o contrato JSON da API. O banco e a API evoluem separados:
 * renomear uma coluna muda só este arquivo, não o React.
 */
class WorkoutPlanResource extends JsonResource
{
    /** Tudo que a página de um plano mostra, carregado de uma vez (sem N+1). */
    public const RELACOES = ['days.exercises', 'user', 'creator', 'updater', 'activeEditors.user'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'is_active' => $this->is_active,
            'version' => $this->version, // o editor devolve isso ao salvar (controle otimista)
            'goal' => $this->goal,
            'level' => $this->level,
            'equipment' => $this->equipment,
            'created_at' => $this->created_at?->toIso8601String(),
            // De quem é o plano, e se é de quem está vendo (o personal vê planos dos alunos).
            'is_mine' => $this->user_id === $request->user()?->id,
            'owner' => new PersonResource($this->whenLoaded('user')),
            // Autoria: "montado pelo personal Carlos · editado por você".
            'created_by' => new PersonResource($this->whenLoaded('creator')),
            'updated_by' => new PersonResource($this->whenLoaded('updater')),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // Quem mais está com o editor aberto agora (fora quem está vendo).
            'editing_now' => $this->whenLoaded('activeEditors', fn () => self::editorsExceptMe($this->resource, $request)),
            'days' => $this->whenLoaded('days', fn () => $this->days->map(fn ($day) => [
                'id' => $day->id, // necessário para iniciar uma sessão desse dia
                'weekday' => $day->weekday,
                'name' => $day->name,
                'focus' => $day->focus,
                'exercises' => $day->relationLoaded('exercises')
                    ? $day->exercises->map(fn ($ex) => [
                        'id' => $ex->id,
                        'name' => $ex->name,
                        'sets' => $ex->sets,
                        'reps' => $ex->reps,
                        'rest' => $ex->rest,
                    ])
                    : [],
            ])),
        ];
    }

    /** Quem está com o editor aberto, menos quem pergunta (ninguém precisa ser avisado de si mesmo). */
    public static function editorsExceptMe($plan, Request $request)
    {
        $plan->loadMissing('activeEditors.user');

        return PersonResource::collection(
            $plan->activeEditors->reject(fn ($p) => $p->user_id === $request->user()?->id)->pluck('user')->values()
        );
    }
}
