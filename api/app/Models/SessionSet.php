<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionSet extends Model
{
    protected $fillable = ['set_number', 'load_kg', 'reps'];

    // 'float' e não 'decimal:2': o cast decimal devolve texto ("32.50"), e o
    // front teria que converter. A coluna continua decimal no banco.
    protected $casts = [
        'set_number' => 'integer',
        'load_kg' => 'float',
        'reps' => 'integer',
    ];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(SessionExercise::class, 'session_exercise_id');
    }
}
