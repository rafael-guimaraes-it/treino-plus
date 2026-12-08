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
            'titulo' => $this->title,
            'ativo' => $this->is_active,
            'versao' => $this->version, // o editor devolve isso ao salvar (controle otimista)
            'goal' => $this->goal,
            'level' => $this->level,
            'equipment' => $this->equipment,
            'criado_em' => $this->created_at?->toIso8601String(),
            // De quem é o plano, e se é de quem está vendo (o personal vê planos dos alunos).
            'e_meu' => $eu && $this->user_id === $eu->id,
            'dono' => $this->whenLoaded('user', fn () => $this->pessoa($this->user, $eu)),
            // Autoria: "montado pelo personal Carlos · editado por você".
            'montado_por' => $this->whenLoaded('creator', fn () => $this->pessoa($this->creator, $eu)),
            'editado_por' => $this->whenLoaded('updater', fn () => $this->pessoa($this->updater, $eu)),
            'editado_em' => $this->updated_at?->toIso8601String(),
            // Quem mais está com o editor aberto agora (fora quem está vendo).
            'editando_agora' => $this->whenLoaded('activeEditors', fn () => $this->activeEditors
                ->reject(fn ($p) => $eu && $p->user_id === $eu->id)
                ->map(fn ($p) => $this->pessoa($p->user, $eu))
                ->values()),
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

    private function pessoa($user, $eu): ?array
    {
        return $user ? [
            'id' => $user->id,
            'nome' => $user->name,
            'papel' => $user->role,
            'sou_eu' => $eu && $user->id === $eu->id,
        ] : null;
    }
}
