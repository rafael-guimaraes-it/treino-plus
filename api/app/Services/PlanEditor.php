<?php

namespace App\Services;

use App\Exceptions\PlanVersionConflict;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria planos e aplica a edição deles. (Usado pelo aluno e pelo personal.)
 *
 * Edição:
 *
 * Atualiza NO LUGAR o que já existe (mesmo id), cria o que é novo e remove o que saiu.
 * Apagar tudo e recriar seria mais simples — e destruiria o histórico: cada série
 * registrada aponta para o exercício do plano pelo id; exercício recriado = id novo =
 * gráfico de progresso, "último treino" e sugestão de carga começando do zero.
 */
class PlanEditor
{
    /**
     * Cria um plano para $dono, montado por $autor (o próprio aluno, ou o personal dele).
     * O dono vem do parâmetro, nunca do corpo da requisição.
     */
    public function create(User $dono, User $autor, array $data): WorkoutPlan
    {
        return DB::transaction(function () use ($dono, $autor, $data) {
            $plan = $dono->plans()->make([
                'title' => $data['titulo'],
                'goal' => $data['goal'],
                'level' => $data['level'],
                'equipment' => $data['equipment'],
                // Vira ativo só se o dono não tiver outro: o 1º plano já aparece em "Hoje",
                // mas um plano novo não "rouba" o lugar do plano em uso.
                'is_active' => ! $dono->plans()->where('is_active', true)->exists(),
            ]);
            $plan->created_by = $autor->id;
            $plan->updated_by = $autor->id;
            $plan->save();

            foreach ($data['dias'] as $i => $dia) {
                $day = $plan->days()->create([
                    'weekday' => $dia['dia_semana'], 'position' => $i, 'name' => $dia['nome'], 'focus' => $dia['foco'],
                ]);
                foreach ($dia['exercicios'] as $j => $ex) {
                    $day->exercises()->create([
                        'position' => $j, 'name' => $ex['nome'], 'sets' => $ex['series'],
                        'reps' => $ex['repeticoes'], 'rest' => $ex['descanso'],
                    ]);
                }
            }

            return $plan;
        });
    }

    /**
     * @throws ValidationException ids que não são deste plano
     * @throws PlanVersionConflict outra edição foi salva no meio
     */
    public function apply(WorkoutPlan $plan, array $data, User $autor): WorkoutPlan
    {
        $plan->loadMissing('days.exercises');
        $this->assertIdsBelongToPlan($plan, $data['dias']);

        DB::transaction(function () use ($plan, $data, $autor) {
            // Compara-e-troca atômico: só atualiza se a versão ainda for a que a pessoa abriu.
            // Num único UPDATE, não há janela entre "conferir" e "gravar" para outra edição entrar.
            $atualizou = WorkoutPlan::whereKey($plan->id)
                ->where('version', $data['versao'])
                ->update([
                    'title' => $data['titulo'],
                    'version' => $data['versao'] + 1,
                    'updated_by' => $autor->id, // "editado por" — o aluno ou o personal
                    'updated_at' => now(),
                ]);

            if ($atualizou === 0) {
                throw new PlanVersionConflict;
            }

            $this->syncDays($plan, $data['dias']);
        });

        return $plan->refresh()->load('days.exercises');
    }

    private function syncDays(WorkoutPlan $plan, array $dias): void
    {
        $mantidos = collect($dias)->pluck('id')->filter()->all();

        // Dia removido: some do plano. Os treinos já feitos nele ficam (plan_day_id vira null).
        $plan->days()->whereNotIn('id', $mantidos)->get()->each->delete();

        // Trocar dois dias de lugar (segunda ↔ quarta) bateria no índice único
        // (plano, dia da semana) no meio da troca. Por isso, primeiro todos os dias
        // mantidos vão para valores provisórios (11–17), depois para os definitivos.
        $plan->days()->whereIn('id', $mantidos)->update(['weekday' => DB::raw('weekday + 10')]);

        foreach (array_values($dias) as $pos => $dia) {
            $campos = ['weekday' => $dia['dia_semana'], 'position' => $pos, 'name' => $dia['nome'], 'focus' => $dia['foco']];

            $day = isset($dia['id'])
                ? tap($plan->days()->findOrFail($dia['id']))->update($campos)
                : $plan->days()->create($campos);

            $this->syncExercises($day, $dia['exercicios']);
        }
    }

    private function syncExercises($day, array $exercicios): void
    {
        $mantidos = collect($exercicios)->pluck('id')->filter()->all();

        // Exercício removido: os treinos já registrados ficam (o snapshot da sessão guarda o nome).
        $day->exercises()->whereNotIn('id', $mantidos)->get()->each->delete();

        foreach (array_values($exercicios) as $pos => $ex) {
            $campos = [
                'position' => $pos,
                'name' => $ex['nome'],
                'sets' => $ex['series'],
                'reps' => $ex['repeticoes'],
                'rest' => $ex['descanso'],
            ];

            isset($ex['id'])
                ? $day->exercises()->findOrFail($ex['id'])->update($campos)
                : $day->exercises()->create($campos);
        }
    }

    /**
     * Os ids enviados precisam ser DESTE plano (e o exercício, do MESMO dia).
     * Sem isso, mandar o id de um exercício de outra pessoa o "puxaria" para cá.
     */
    private function assertIdsBelongToPlan(WorkoutPlan $plan, array $dias): void
    {
        $exerciciosPorDia = $plan->days->mapWithKeys(fn ($d) => [$d->id => $d->exercises->pluck('id')->all()]);

        foreach ($dias as $i => $dia) {
            $diaId = $dia['id'] ?? null;

            if ($diaId !== null && ! $exerciciosPorDia->has($diaId)) {
                throw ValidationException::withMessages(["dias.{$i}.id" => 'Dia que não é deste plano.']);
            }

            foreach ($dia['exercicios'] as $j => $ex) {
                $exId = $ex['id'] ?? null;
                if ($exId === null) {
                    continue;
                }
                if ($diaId === null || ! in_array($exId, $exerciciosPorDia[$diaId], true)) {
                    throw ValidationException::withMessages([
                        "dias.{$i}.exercicios.{$j}.id" => 'Exercício que não é deste dia do plano.',
                    ]);
                }
            }
        }
    }
}
