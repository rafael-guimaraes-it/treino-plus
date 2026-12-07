<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionExercise extends Model
{
    protected $fillable = ['plan_exercise_id', 'position', 'name', 'sets', 'reps', 'done', 'done_at'];

    protected $casts = [
        'done' => 'boolean',
        'done_at' => 'datetime',
        'sets' => 'integer',
        'position' => 'integer',
    ];

    // Pode ser null: o exercício do plano pode ter sido apagado (o snapshot fica).
    public function planExercise(): BelongsTo
    {
        return $this->belongsTo(PlanExercise::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }
}
