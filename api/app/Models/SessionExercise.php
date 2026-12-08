<?php

namespace App\Models;

use App\Enums\SuggestionSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionExercise extends Model
{
    protected $fillable = [
        'plan_exercise_id', 'position', 'name', 'sets', 'reps', 'done', 'done_at',
        'suggested_load_kg', 'suggested_reps', 'suggestion_reason', 'suggestion_source',
    ];

    protected $casts = [
        'done' => 'boolean',
        'done_at' => 'datetime',
        'suggested_load_kg' => 'float',
        'suggestion_source' => SuggestionSource::class,
        'sets' => 'integer',
        'position' => 'integer',
    ];

    // Pode ser null: o exercício do plano pode ter sido apagado (o snapshot fica).
    public function planExercise(): BelongsTo
    {
        return $this->belongsTo(PlanExercise::class);
    }

    public function performedSets(): HasMany
    {
        // "performedSets" e não "sets": a coluna `sets` (séries planejadas) já usa esse nome.
        return $this->hasMany(SessionSet::class)->orderBy('set_number');
    }

    /**
     * Ao salvar uma série: completou todas as planejadas → marca como feito.
     * Só promove, nunca desmarca: um "feito" marcado à mão (ex.: pulou uma
     * série) continua valendo.
     */
    public function markDoneIfAllSetsLogged(): void
    {
        if (! $this->done && $this->performedSets()->count() >= $this->sets) {
            $this->update(['done' => true, 'done_at' => now()]);
        }
    }

    /** Ao apagar uma série: se ficou faltando alguma, deixa de estar feito. */
    public function unmarkDoneIfSetsMissing(): void
    {
        if ($this->done && $this->performedSets()->count() < $this->sets) {
            $this->update(['done' => false, 'done_at' => null]);
        }
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }
}
