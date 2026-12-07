<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutPlan extends Model
{
    protected $fillable = ['title', 'goal', 'level', 'equipment'];

    public function days(): HasMany
    {
        return $this->hasMany(PlanDay::class)->orderBy('position');
    }
}
