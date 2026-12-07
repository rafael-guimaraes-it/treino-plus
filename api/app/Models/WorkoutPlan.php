<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class WorkoutPlan extends Model
{
    protected $fillable = ['title', 'goal', 'level', 'equipment', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function days(): HasMany
    {
        return $this->hasMany(PlanDay::class)->orderBy('position');
    }

    /**
     * Torna este o plano ativo. Desativa o anterior e ativa este numa transação:
     * a ordem importa — ativar antes de desativar bateria no índice único.
     */
    public function activate(): void
    {
        DB::transaction(function () {
            static::where('is_active', true)->whereKeyNot($this->id)->update(['is_active' => false]);
            $this->update(['is_active' => true]);
        });
    }
}
