<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutSession extends Model
{
    protected $fillable = ['plan_day_id', 'day_name', 'date', 'user_id'];

    // Sem cast 'date' de propósito: o cast gravaria "2026-12-07 00:00:00", e a busca
    // por "2026-12-07" no firstOrCreate não acharia a sessão do dia. Texto Y-m-d puro
    // compara certo e ordena certo.

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function planDay(): BelongsTo
    {
        return $this->belongsTo(PlanDay::class);
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(SessionExercise::class)->orderBy('position');
    }
}
