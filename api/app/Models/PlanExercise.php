<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanExercise extends Model
{
    protected $fillable = ['position', 'name', 'sets', 'reps', 'rest'];

    protected $casts = ['sets' => 'integer', 'position' => 'integer'];

    public function day(): BelongsTo
    {
        return $this->belongsTo(PlanDay::class, 'plan_day_id');
    }
}
