<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Enums\TrainerStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// role é fillable (vem do cadastro, validado). personal_id e invite_code NÃO:
// só mudam pelos métodos abaixo, nunca por um campo enviado pelo cliente.
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Mesmo padrão da coluna: um usuário recém-criado já é aluno sem precisar recarregar do banco.
    protected $attributes = ['role' => 'student'];

    // Sem letras e números que se confundem (O/0, I/1/L): o código é ditado e digitado.
    private const ALFABETO_CONVITE = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** O personal deste aluno (null se não tem). */
    public function personal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'personal_id');
    }

    /** Os alunos deste personal. */
    public function alunos(): HasMany
    {
        return $this->hasMany(User::class, 'personal_id');
    }

    public function isPersonal(): bool
    {
        return $this->role === Role::Trainer;
    }

    /** Personal aprovado: o único que tem código de convite e acesso a alunos. */
    public function isApprovedPersonal(): bool
    {
        return $this->isPersonal() && $this->personal_status === TrainerStatus::Approved;
    }

    /**
     * Este usuário é o personal de $aluno? (o aluno entrou com o código dele)
     * Confere o status a cada pedido: um personal recusado depois de aprovado
     * perde o acesso aos alunos na hora, sem precisar desfazer vínculo nenhum.
     */
    public function isPersonalOf(User $aluno): bool
    {
        return $this->isApprovedPersonal() && $aluno->personal_id === $this->id;
    }

    /** Aprova o personal (hoje pelo comando treino:personal; depois, pela tela de admin). */
    public function approveAsPersonal(): void
    {
        $this->forceFill(['personal_status' => TrainerStatus::Approved, 'personal_reviewed_at' => now()])->save();

        if (! $this->invite_code) {
            $this->regenerateInviteCode(); // o código só existe depois de aprovado
        }
    }

    /** Recusa (ou suspende) o personal: o código deixa de valer e ele para de ver os alunos. */
    public function rejectAsPersonal(): void
    {
        $this->forceFill([
            'personal_status' => TrainerStatus::Rejected,
            'personal_reviewed_at' => now(),
            'invite_code' => null,
        ])->save();
    }

    /** Gera (ou troca) o código de convite. O antigo deixa de valer; quem já entrou continua. */
    public function regenerateInviteCode(): string
    {
        do {
            $codigo = collect(range(1, 6))
                ->map(fn () => self::ALFABETO_CONVITE[random_int(0, strlen(self::ALFABETO_CONVITE) - 1)])
                ->implode('');
        } while (self::where('invite_code', $codigo)->exists());

        $this->forceFill(['invite_code' => $codigo])->save();

        return $codigo;
    }

    public function plans(): HasMany
    {
        return $this->hasMany(WorkoutPlan::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'personal_status' => TrainerStatus::class,
        ];
    }
}
