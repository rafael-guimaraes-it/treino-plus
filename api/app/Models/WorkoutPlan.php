<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class WorkoutPlan extends Model
{
    // user_id fora do fillable de propósito: o dono vem de $user->plans()->create(),
    // nunca de um campo que o cliente possa mandar no corpo da requisição.
    protected $fillable = ['title', 'goal', 'level', 'equipment', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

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
            // Só os planos do MESMO usuário: ativar o meu não desativa o de outra pessoa.
            static::where('user_id', $this->user_id)->where('is_active', true)->whereKeyNot($this->id)
                ->update(['is_active' => false]);
            $this->update(['is_active' => true]);
        });
    }
}
