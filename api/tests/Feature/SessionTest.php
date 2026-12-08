<?php

namespace Tests\Feature;

use App\Models\WorkoutPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    /** Cria um plano salvo pela própria API e devolve o JSON dele. */
    private function criarPlano(): array
    {
        return $this->postJson('/api/plans', [
            'goal' => 'hipertrofia',
            'level' => 'iniciante',
            'equipment' => 'academia_completa',
            'titulo' => 'Plano de teste',
            'dias' => [[
                'dia_semana' => 1,
                'nome' => 'Dia A',
                'foco' => 'Peito',
                'exercicios' => [
                    ['nome' => 'Supino', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '60s'],
                    ['nome' => 'Crucifixo', 'series' => 3, 'repeticoes' => '12', 'descanso' => '45s'],
                ],
            ]],
        ])->assertCreated()->json('data');
    }

    public function test_inicia_sessao_copiando_os_exercicios_do_dia(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];

        $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])
            ->assertCreated()
            ->assertJsonPath('data.data_sessao', '2026-12-07')
            ->assertJsonPath('data.dia_nome', 'Dia A')
            ->assertJsonCount(2, 'data.exercicios')
            ->assertJsonPath('data.exercicios.0.nome', 'Supino')
            ->assertJsonPath('data.exercicios.0.descanso', '60s')
            ->assertJsonPath('data.exercicios.0.feito', false)
            ->assertJsonPath('data.plano_id', fn ($id) => is_int($id));
    }

    public function test_iniciar_de_novo_no_mesmo_dia_retoma_a_mesma_sessao(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];

        $primeira = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07']);
        $exId = $primeira->json('data.exercicios.0.id');
        $sessaoId = $primeira->json('data.id');

        $this->patchJson("/api/sessions/{$sessaoId}/exercises/{$exId}", ['feito' => true])->assertOk();

        // "Treinar hoje" de novo (ex.: a página recarregou): mesma sessão, check preservado.
        $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])
            ->assertOk()
            ->assertJsonPath('data.id', $sessaoId)
            ->assertJsonPath('data.exercicios.0.feito', true);

        $this->assertDatabaseCount('workout_sessions', 1);
    }

    public function test_outra_data_cria_outra_sessao(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];

        $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])->assertCreated();
        $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-14'])->assertCreated();

        $this->assertDatabaseCount('workout_sessions', 2);
    }

    public function test_data_invalida_e_recusada(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];

        $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '07/12/2026'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date');
    }

    public function test_marca_e_desmarca_exercicio(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];
        $sessao = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])->json('data');
        $url = "/api/sessions/{$sessao['id']}/exercises/{$sessao['exercicios'][1]['id']}";

        $this->patchJson($url, ['feito' => true])->assertOk()->assertJson(['feito' => true]);
        $this->assertDatabaseHas('session_exercises', ['id' => $sessao['exercicios'][1]['id'], 'done' => true]);

        $this->patchJson($url, ['feito' => false])->assertOk()->assertJson(['feito' => false]);
        $this->assertDatabaseHas('session_exercises', ['id' => $sessao['exercicios'][1]['id'], 'done_at' => null]);
    }

    public function test_nao_marca_exercicio_de_outra_sessao(): void
    {
        $dayId = $this->criarPlano()['dias'][0]['id'];
        $s1 = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])->json('data');
        $s2 = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-14'])->json('data');

        // Exercício da sessão 1 usado na URL da sessão 2 → 404 (scopeBindings).
        $this->patchJson("/api/sessions/{$s2['id']}/exercises/{$s1['exercicios'][0]['id']}", ['feito' => true])
            ->assertNotFound();
    }

    public function test_excluir_o_plano_mantem_o_historico_de_sessoes(): void
    {
        $plano = $this->criarPlano();
        $dayId = $plano['dias'][0]['id'];
        $sessao = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => '2026-12-07'])->json('data');

        $this->deleteJson("/api/plans/{$plano['id']}")->assertNoContent();

        $this->assertNull(WorkoutPlan::find($plano['id']));

        // A sessão continua lá, com a "foto" dos exercícios.
        $this->getJson("/api/sessions/{$sessao['id']}")
            ->assertOk()
            ->assertJsonPath('data.plan_day_id', null)
            ->assertJsonPath('data.plano_id', null)
            ->assertJsonPath('data.exercicios.0.descanso', null)
            ->assertJsonPath('data.dia_nome', 'Dia A')
            ->assertJsonPath('data.exercicios.0.nome', 'Supino');
    }
}
