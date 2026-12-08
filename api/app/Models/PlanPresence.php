<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Fulano está com o editor deste plano aberto" — válido até $until. */
class PlanPresence extends Model
{
    public $timestamps = false;

    protected $fillable = ['workout_plan_id', 'user_id', 'until'];

    protected $casts = ['until' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
