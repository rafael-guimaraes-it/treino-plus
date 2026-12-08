<?php

namespace Database\Seeders;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use App\Enums\Role;
use App\Models\SessionExercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\ProgressionRule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dados de demonstração: um plano ABC e ~8 semanas de treinos com progressão realista.
 *
 * Entra com (senha demo12345 nos dois):
 *   demo@treinoplus.dev      — aluno, com 8 semanas de treinos
 *   personal@treinoplus.dev  — personal do aluno demo
 *
 * Feito para um banco NOVO (deploy de demonstração, prints do README):
 *   php artisan migrate:fresh --seeder=DemoSeeder
 * (migrate:fresh APAGA o banco. Não rode no banco com os seus treinos de verdade.)
 *
 * A progressão de carga não é inventada à mão: a cada treino simulado, a carga vem
 * da própria ProgressionRule do app — os dados mostram a regra funcionando.
 * As datas são relativas a hoje, então a demonstração nunca fica "velha".
 */
class DemoSeeder extends Seeder
{
    private const SEMANAS = 8;

    // [nome, séries, reps, descanso, carga inicial (null = peso do corpo), 1RM inicial (ou reps máx.)]
    private const PLANO = [
        ['Dia A - Peito e Tríceps', 'Peito, tríceps', 1, [
            ['Supino reto com barra', 4, '8-12', '90s', 40.0, 55.0],
            ['Supino inclinado com halteres', 3, '10-12', '75s', 14.0, 19.5],
            ['Crucifixo na máquina', 3, '12-15', '60s', 30.0, 45.0],
            ['Tríceps na polia', 3, '10-12', '60s', 20.0, 28.0],
        ]],
        ['Dia B - Costas e Bíceps', 'Costas, bíceps', 3, [
            ['Puxada frontal', 4, '8-12', '90s', 45.0, 61.0],
            ['Remada curvada com barra', 4, '8-12', '90s', 40.0, 55.0],
            ['Barra fixa', 3, '6-10', '90s', null, 7.0],
            ['Rosca direta', 3, '10-12', '60s', 20.0, 28.5],
        ]],
        ['Dia C - Pernas e Ombros', 'Quadríceps, posterior, ombros', 5, [
            ['Agachamento livre', 4, '6-8', '120s', 60.0, 76.0],
            ['Leg press 45°', 3, '10-12', '90s', 120.0, 170.0],
            ['Desenvolvimento com halteres', 3, '8-12', '75s', 16.0, 22.0],
            ['Elevação lateral', 3, '12-15', '45s', 8.0, 13.0],
        ]],
    ];

    public function run(): void
    {
        mt_srand(42); // determinístico: rodar de novo gera os mesmos números
        $regra = new ProgressionRule;

        DB::transaction(function () use ($regra) {
            $personal = User::create([
                'name' => 'Carlos Souza',
                'email' => 'personal@treinoplus.dev',
                'password' => 'demo12345', // vira hash pelo cast 'hashed' do model
                'role' => Role::Trainer,
            ]);
            $personal->approveAsPersonal(); // já aprovado, para a demonstração funcionar de cara

            $usuario = User::create([
                'name' => 'Aluno Demo',
                'email' => 'demo@treinoplus.dev',
                'password' => 'demo12345',
            ]);
            $usuario->forceFill(['personal_id' => $personal->id])->save();

            // Montado pelo personal para o aluno: a tela mostra "montado pelo personal Carlos".
            $plano = $usuario->plans()->make([
                'title' => 'Hipertrofia ABC — 3x por semana',
                'goal' => Goal::Hypertrophy,
                'level' => Level::Intermediate,
                'equipment' => Equipment::FullGym,
                'is_active' => true,
            ]);
            $plano->created_by = $personal->id;
            $plano->updated_by = $personal->id;
            $plano->save();

            $hoje = Carbon::today();
            $primeiraSegunda = $hoje->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(self::SEMANAS);

            foreach (self::PLANO as $posDia => [$nomeDia, $foco, $diaSemana, $exercicios]) {
                $dia = $plano->days()->create([
                    'weekday' => $diaSemana, 'position' => $posDia, 'name' => $nomeDia, 'focus' => $foco,
                ]);
                $doPlano = [];
                foreach ($exercicios as $pos => [$nome, $series, $reps, $descanso]) {
                    $doPlano[] = $dia->exercises()->create([
                        'position' => $pos, 'name' => $nome, 'sets' => $series, 'reps' => $reps, 'rest' => $descanso,
                    ]);
                }

                // Estado de cada exercício ao longo das semanas.
                $estado = array_map(fn ($e) => ['carga' => $e[4], 'capacidade' => $e[5], 'historico' => []], $exercicios);

                for ($semana = 0; $semana < self::SEMANAS; $semana++) {
                    $data = $primeiraSegunda->copy()->addWeeks($semana)->addDays($diaSemana - 1);
                    if ($data->gte($hoje)) {
                        break; // o treino de hoje fica para quem estiver usando
                    }
                    if ($semana === 2 && $diaSemana === 5) {
                        continue; // uma sexta perdida: dados reais têm falhas
                    }

                    $sessao = WorkoutSession::create([
                        'plan_day_id' => $dia->id, 'day_name' => $nomeDia, 'date' => $data->toDateString(),
                        'user_id' => $usuario->id,
                    ]);

                    foreach ($doPlano as $i => $exPlano) {
                        $ex = $sessao->exercises()->create([
                            'plan_exercise_id' => $exPlano->id, 'position' => $exPlano->position,
                            'name' => $exPlano->name, 'sets' => $exPlano->sets, 'reps' => $exPlano->reps,
                        ]);
                        $series = $this->simular($estado[$i], $exPlano->sets, $exPlano->reps);
                        $this->gravar($ex, $series);

                        // Próximo treino: a carga que a regra do app sugeriria.
                        array_unshift($estado[$i]['historico'], ['date' => $data->toDateString(), 'sets' => $series]);
                        if ($estado[$i]['carga'] !== null) {
                            $estado[$i]['carga'] = $regra->suggest($estado[$i]['historico'], $exPlano->reps, $exPlano->sets)['load_kg'];
                            $estado[$i]['capacidade'] *= 1 + mt_rand(15, 35) / 1000; // força cresce 1,5–3,5% por treino (iniciante-intermediário)
                        } else {
                            $estado[$i]['capacidade'] += mt_rand(2, 6) / 10;          // +0,2–0,6 rep por treino
                        }
                    }
                }
            }
        });
    }

    /** Séries de um treino: reps que a "capacidade" permite com a carga, com cansaço entre séries. */
    private function simular(array $estado, int $series, string $faixa): array
    {
        [$min, $max] = ProgressionRule::faixa($faixa);
        $resultado = [];

        for ($s = 1; $s <= $series; $s++) {
            if ($estado['carga'] === null) {
                $possiveis = (int) floor($estado['capacidade']) - ($s - 1);
            } else {
                // Epley invertida: reps possíveis = 30 × (1RM / carga − 1), menos o cansaço.
                $possiveis = (int) floor(30 * ($estado['capacidade'] / $estado['carga'] - 1)) - intdiv($s - 1, 2) - mt_rand(0, 1);
            }
            // Ninguém passa do topo da faixa de propósito; e quase ninguém despenca muito abaixo.
            $reps = max($min - 2, min($max, $possiveis));
            $resultado[] = ['set_number' => $s, 'load_kg' => $estado['carga'], 'reps' => $reps];
        }

        return $resultado;
    }

    private function gravar(SessionExercise $ex, array $series): void
    {
        foreach ($series as $s) {
            $ex->performedSets()->create([
                'set_number' => $s['set_number'], 'load_kg' => $s['load_kg'], 'reps' => $s['reps'],
            ]);
        }
        $ex->update(['done' => true, 'done_at' => now()]);
    }
}
