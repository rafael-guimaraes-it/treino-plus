<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Os planos e treinos criados antes do login não têm dono (ninguém os vê).
 * Este comando passa todos eles para um usuário:
 *
 *   php artisan treino:assumir-dados voce@email.com
 *
 * Explícito de propósito: dar dados para "o primeiro que se cadastrar"
 * automaticamente seria uma brecha no dia em que o app estivesse publicado.
 */
class ClaimOrphanData extends Command
{
    protected $signature = 'treino:assumir-dados {email : e-mail do usuário que vai receber os dados}';

    protected $description = 'Passa os planos e treinos sem dono (criados antes do login) para um usuário';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Nenhum usuário com esse e-mail. Cadastre-se no app primeiro.');

            return self::FAILURE;
        }

        [$planos, $sessoes] = DB::transaction(function () use ($user) {
            // Se o usuário já tem plano ativo, o ativo antigo deixa de ser
            // (só pode haver um ativo por usuário — o índice do banco garante).
            if ($user->plans()->where('is_active', true)->exists()) {
                WorkoutPlan::whereNull('user_id')->update(['is_active' => false]);
            }

            return [
                WorkoutPlan::whereNull('user_id')->update(['user_id' => $user->id]),
                WorkoutSession::whereNull('user_id')->update(['user_id' => $user->id]),
            ];
        });

        $this->info("{$planos} plano(s) e {$sessoes} treino(s) agora são de {$user->email}.");

        return self::SUCCESS;
    }
}
