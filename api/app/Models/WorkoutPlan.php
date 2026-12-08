<?php

namespace App\Models;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class WorkoutPlan extends Model
{
    // user_id fora do fillable de propósito: o dono vem de $user->plans()->create(),
    // nunca de um campo que o cliente possa mandar no corpo da requisição.
    protected $fillable = ['title', 'goal', 'level', 'equipment', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'version' => 'integer',
        'goal' => Goal::class,
        'level' => Level::class,
        'equipment' => Equipment::class,
    ];

    // Mesmo padrão da coluna no banco: sem isto, um plano recém-criado sairia
    // com "versao": null na resposta (o default só existe do lado do banco).
    protected $attributes = ['version' => 1];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Quem montou o plano (o próprio aluno, ou o personal dele). */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Quem salvou a última edição. */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Quem está com o editor aberto agora (presenças ainda válidas). */
    public function activeEditors(): HasMany
    {
        return $this->hasMany(PlanPresence::class)->where('until', '>', now());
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
