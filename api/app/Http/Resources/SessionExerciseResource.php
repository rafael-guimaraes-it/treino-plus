<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionExerciseResource extends JsonResource
{
    /** Séries do último treino desse exercício, quando quem monta a resposta calculou. */
    private ?array $ultimoTreino = null;

    private bool $comUltimoTreino = false;

    /** recorde / pronto_pra_subir deste exercício (Achievements::forExercise) */
    private array $conquistas = [];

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
            'nome' => $this->name,
            'series' => $this->sets,
            'repeticoes' => $this->reps,
            // Descanso não entra no snapshot (não importa pro histórico): vem do plano, se ele ainda existir.
            'descanso' => $this->planExercise?->rest,
            'feito' => $this->done,
            'series_feitas' => $this->performedSets->map(fn ($s) => [
                'serie' => $s->set_number,
                'carga_kg' => $s->load_kg,
                'reps' => $s->reps,
            ]),
            'sugestao' => $this->suggestion_source ? [
                'carga_kg' => $this->suggested_load_kg,
                'reps' => $this->suggested_reps,
                'motivo' => $this->suggestion_reason,
                'fonte' => $this->suggestion_source, // 'ia' ou 'regra'
            ] : null,
            'recorde' => $this->conquistas['recorde'] ?? null,
            'pronto_pra_subir' => $this->conquistas['pronto_pra_subir'] ?? null,
            // Só aparece na resposta da sessão inteira. Na resposta de salvar uma série
            // ele não muda, então o front mantém o que já tinha.
            ...($this->comUltimoTreino ? ['ultimo_treino' => $this->ultimoTreino] : []),
        ];
    }
}
