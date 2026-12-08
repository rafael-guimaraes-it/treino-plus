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
    /** Tudo que a página de um plano mostra, carregado de uma vez (sem N+1). */
    public const RELACOES = ['days.exercises', 'user', 'creator', 'updater', 'activeEditors.user'];

    public function toArray(Request $request): array
    {
        $eu = $request->user();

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
            'is_mine' => $eu && $this->user_id === $eu->id,
            'owner' => $this->whenLoaded('user', fn () => $this->pessoa($this->user, $eu)),
            // Autoria: "montado pelo personal Carlos · editado por você".
            'created_by' => $this->whenLoaded('creator', fn () => $this->pessoa($this->creator, $eu)),
            'updated_by' => $this->whenLoaded('updater', fn () => $this->pessoa($this->updater, $eu)),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // Quem mais está com o editor aberto agora (fora quem está vendo).
            'editing_now' => $this->whenLoaded('activeEditors', fn () => $this->activeEditors
                ->reject(fn ($p) => $eu && $p->user_id === $eu->id)
                ->map(fn ($p) => $this->pessoa($p->user, $eu))
                ->values()),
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

    private function pessoa($user, $eu): ?array
    {
        return $user ? [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'is_me' => $eu && $user->id === $eu->id,
        ] : null;
    }
}
