<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\TrainerStatus;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Aprovação de personais pelo terminal — faz o papel do admin até a tela de admin existir.
 * (A tela vai chamar os mesmos métodos do model: approveAsPersonal / rejectAsPersonal.)
 *
 *   php artisan treino:personal                       lista os pendentes
 *   php artisan treino:personal email --aprovar       aprova (e gera o código de convite)
 *   php artisan treino:personal email --recusar       recusa / suspende (perde acesso aos alunos)
 */
class ReviewPersonal extends Command
{
    protected $signature = 'treino:personal {email? : e-mail do personal} {--aprovar} {--recusar}';

    protected $description = 'Lista, aprova ou recusa cadastros de personal';

    public function handle(): int
    {
        if (! $this->argument('email')) {
            $pendentes = User::where('role', Role::Trainer)->where('personal_status', TrainerStatus::Pending)->get();

            if ($pendentes->isEmpty()) {
                $this->info('Nenhum personal aguardando aprovação.');
            } else {
                $this->table(['Nome', 'E-mail', 'Cadastro'], $pendentes->map(fn ($u) => [
                    $u->name, $u->email, $u->created_at?->format('d/m/Y H:i'),
                ]));
            }

            return self::SUCCESS;
        }

        $user = User::where('email', $this->argument('email'))->where('role', Role::Trainer)->first();

        if (! $user) {
            $this->error('Nenhum personal com esse e-mail.');

            return self::FAILURE;
        }

        if ($this->option('aprovar') === $this->option('recusar')) {
            $this->error('Use --aprovar ou --recusar (um dos dois).');

            return self::FAILURE;
        }

        if ($this->option('aprovar')) {
            $user->approveAsPersonal();
            $this->info("Aprovado: {$user->name}. Código de convite: {$user->invite_code}");
        } else {
            $user->rejectAsPersonal();
            $this->info("Recusado: {$user->name}. Sem código e sem acesso aos alunos a partir de agora.");
        }

        return self::SUCCESS;
    }
}
