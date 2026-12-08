<?php

namespace App\Http\Resources;

use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Services\Achievements;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionExerciseResource extends JsonResource
{
    /** Séries do último treino desse exercício, quando quem monta a resposta calculou. */
    private ?array $ultimoTreino = null;

    private bool $comUltimoTreino = false;

    /** recorde / pronto_pra_subir deste exercício (Achievements::forExercise) */
    private array $conquistas = [];

    /**
     * Um exercício da sessão recarregado do banco, com as conquistas de agora
     * (ex.: o recorde que a série acabou de bater). Usado ao marcar e ao registrar séries.
     */
    public static function fresh(WorkoutSession $session, SessionExercise $exercise, Achievements $achievements): static
    {
        $exercise = $exercise->fresh(['planExercise', 'performedSets']);
        $antes = $achievements->bestsBefore($session->loadMissing('exercises'))[$exercise->id] ?? null;

        return (new static($exercise))->comConquistas($achievements->forExercise($exercise, $antes));
    }

    public function comConquistas(array $conquistas): static
    {
        $this->conquistas = $conquistas;

        return $this;
    }

    public function comUltimoTreino(?array $ultimo): static
    {
        $this->ultimoTreino = $ultimo;
        $this->comUltimoTreino = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sets' => $this->sets,
            'reps' => $this->reps,
            // Descanso não entra no snapshot (não importa pro histórico): vem do plano, se ele ainda existir.
            'rest' => $this->planExercise?->rest,
            'done' => $this->done,
            'performed_sets' => $this->performedSets->map(fn ($s) => [
                'set_number' => $s->set_number,
                'load_kg' => $s->load_kg,
                'reps' => $s->reps,
            ]),
            'suggestion' => $this->suggestion_source ? [
                'load_kg' => $this->suggested_load_kg,
                'reps' => $this->suggested_reps,
                'reason' => $this->suggestion_reason,
                'source' => $this->suggestion_source, // 'ai' ou 'rule' (enum SuggestionSource)
            ] : null,
            'record' => $this->conquistas['record'] ?? null,
            'ready_to_progress' => $this->conquistas['ready_to_progress'] ?? null,
            // Só aparece na resposta da sessão inteira. Na resposta de salvar uma série
            // ele não muda, então o front mantém o que já tinha.
            ...($this->comUltimoTreino ? ['last_session' => $this->ultimoTreino] : []),
        ];
    }
}
