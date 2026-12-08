<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class SetTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private int $dayId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dayId = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia',
            'level' => 'iniciante',
            'equipment' => 'academia_completa',
            'title' => 'Plano de teste',
            'days' => [[
                'weekday' => 1,
                'name' => 'Dia A',
                'focus' => 'Peito',
                'exercises' => [
                    ['name' => 'Supino', 'sets' => 2, 'reps' => '8-12', 'rest' => '60s'],
                    ['name' => 'Flexão', 'sets' => 3, 'reps' => '15', 'rest' => '45s'],
                ],
            ]],
        ])->json('data.days.0.id');
    }

    /** Abre a sessão da data e devolve [id da sessão, id do supino, id da flexão]. */
    private function sessao(string $data = '2026-12-07'): array
    {
        $s = $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => $data])->json('data');

        return [$s['id'], $s['exercises'][0]['id'], $s['exercises'][1]['id']];
    }

    private function serie(int $sessao, int $ex, int $n): string
    {
        return "/api/sessions/{$sessao}/exercises/{$ex}/sets/{$n}";
    }

    public function test_registra_uma_serie_com_carga_decimal(): void
    {
        [$s, $supino] = $this->sessao();

        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 32.5, 'reps' => 10])
            ->assertOk()
            ->assertJsonPath('data.performed_sets.0.set_number', 1)
            ->assertJsonPath('data.performed_sets.0.load_kg', 32.5)
            ->assertJsonPath('data.performed_sets.0.reps', 10)
            ->assertJsonPath('data.done', false); // 1 de 2 séries
    }

    public function test_salvar_a_mesma_serie_de_novo_atualiza_em_vez_de_duplicar(): void
    {
        [$s, $supino] = $this->sessao();

        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10]);
        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10]); // reenvio
        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 32, 'reps' => 8])  // correção
            ->assertJsonCount(1, 'data.performed_sets')
            ->assertJsonPath('data.performed_sets.0.load_kg', 32);

        $this->assertDatabaseCount('session_sets', 1);
    }

    public function test_registrar_todas_as_series_marca_o_exercicio_como_feito(): void
    {
        [$s, $supino] = $this->sessao();

        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10]);
        $this->putJson($this->serie($s, $supino, 2), ['load_kg' => 30, 'reps' => 9])
            ->assertJsonPath('data.done', true);
    }

    public function test_apagar_uma_serie_de_exercicio_completo_desmarca_o_feito(): void
    {
        [$s, $supino] = $this->sessao();
        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10]);
        $this->putJson($this->serie($s, $supino, 2), ['load_kg' => 30, 'reps' => 9]);

        $this->deleteJson($this->serie($s, $supino, 2))
            ->assertOk()
            ->assertJsonPath('data.done', false)
            ->assertJsonCount(1, 'data.performed_sets');
    }

    public function test_feito_marcado_a_mao_nao_e_desfeito_ao_registrar_serie(): void
    {
        [$s, $supino] = $this->sessao();

        // Pulou uma série e marcou como feito na mão.
        $this->patchJson("/api/sessions/{$s}/exercises/{$supino}", ['done' => true]);

        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10])
            ->assertJsonPath('data.done', true);
    }

    public function test_aceita_serie_sem_carga_peso_do_corpo(): void
    {
        [$s, , $flexao] = $this->sessao();

        $this->putJson($this->serie($s, $flexao, 1), ['load_kg' => null, 'reps' => 15])
            ->assertOk()
            ->assertJsonPath('data.performed_sets.0.load_kg', null);
    }

    public function test_recusa_valores_invalidos(): void
    {
        [$s, $supino] = $this->sessao();

        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 'muito', 'reps' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('load_kg');
        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => -1])
            ->assertStatus(422)->assertJsonValidationErrors('reps');
        $this->putJson($this->serie($s, $supino, 1), ['reps' => 10]) // carga ausente ≠ carga null
            ->assertStatus(422)->assertJsonValidationErrors('load_kg');
        $this->putJson($this->serie($s, $supino, 0), ['load_kg' => 30, 'reps' => 10])
            ->assertNotFound();

        $this->assertDatabaseCount('session_sets', 0);
    }

    public function test_nao_registra_serie_em_exercicio_de_outra_sessao(): void
    {
        [, $supinoDia7] = $this->sessao('2026-12-07');
        [$sessaoDia14] = $this->sessao('2026-12-14');

        $this->putJson($this->serie($sessaoDia14, $supinoDia7, 1), ['load_kg' => 30, 'reps' => 10])
            ->assertNotFound();
    }

    public function test_sessao_traz_as_series_do_last_session_anterior(): void
    {
        // Treino antigo (dia 7) e um "futuro" (dia 21), ambos com supino registrado.
        [$s7, $supino7] = $this->sessao('2026-12-07');
        $this->putJson($this->serie($s7, $supino7, 1), ['load_kg' => 30, 'reps' => 10]);
        $this->putJson($this->serie($s7, $supino7, 2), ['load_kg' => 30, 'reps' => 8]);

        [$s21, $supino21] = $this->sessao('2026-12-21');
        $this->putJson($this->serie($s21, $supino21, 1), ['load_kg' => 40, 'reps' => 6]);

        // Sessão do dia 14: o "último treino" é o do dia 7, não o do dia 21.
        $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => '2026-12-14'])
            ->assertJsonPath('data.exercises.0.last_session.date', '2026-12-07')
            ->assertJsonPath('data.exercises.0.last_session.sets.1.reps', 8)
            ->assertJsonPath('data.exercises.0.last_session.sets.0.load_kg', 30)
            ->assertJsonPath('data.exercises.1.last_session', null); // flexão nunca registrada
    }

    public function test_excluir_o_plano_mantem_as_series_registradas(): void
    {
        [$s, $supino] = $this->sessao();
        $this->putJson($this->serie($s, $supino, 1), ['load_kg' => 30, 'reps' => 10]);

        $planoId = $this->getJson("/api/sessions/{$s}")->json('data.plan_id');
        $this->deleteJson("/api/plans/{$planoId}")->assertNoContent();

        $this->getJson("/api/sessions/{$s}")
            ->assertJsonPath('data.exercises.0.performed_sets.0.load_kg', 30);
    }
}
