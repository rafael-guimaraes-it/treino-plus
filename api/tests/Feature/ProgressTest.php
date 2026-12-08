<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private function salvarPlano(string $titulo): array
    {
        return $this->postJson('/api/plans', [
            'goal' => 'hypertrophy',
            'level' => 'beginner',
            'equipment' => 'full_gym',
            'title' => $titulo,
            'days' => [[
                'weekday' => 1,
                'name' => 'Dia A',
                'focus' => 'Peito',
                'exercises' => [
                    ['name' => 'Supino', 'sets' => 3, 'reps' => '8-12', 'rest' => '60s'],
                    ['name' => 'Flexão', 'sets' => 2, 'reps' => '15', 'rest' => '45s'],
                ],
            ]],
        ])->json('data');
    }

    /** Registra séries [[kg, reps], ...] de um exercício (índice no dia) numa data. */
    private function treinar(int $dayId, string $data, int $exIndex, array $series): void
    {
        $s = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => $data])->json('data');
        $exId = $s['exercises'][$exIndex]['id'];
        foreach ($series as $i => [$kg, $reps]) {
            $this->putJson("/api/sessions/{$s['id']}/exercises/{$exId}/sets/".($i + 1), ['load_kg' => $kg, 'reps' => $reps]);
        }
    }

    public function test_sem_plano_ativo_responde_vazio(): void
    {
        $this->getJson('/api/progress')
            ->assertOk()
            ->assertJson(['data' => ['plan' => null, 'exercises' => []]]);
    }

    public function test_calcula_um_ponto_por_treino_em_ordem_de_data(): void
    {
        $dayId = $this->salvarPlano('Plano')['days'][0]['id'];

        // Registrado fora de ordem de propósito.
        $this->treinar($dayId, '2026-12-14', 0, [[32.5, 8], [32.5, 7], [30, 9]]);
        $this->treinar($dayId, '2026-12-07', 0, [[30, 10], [30, 9], [30, 8]]);

        $resp = $this->getJson('/api/progress')->assertOk()
            ->assertJsonPath('data.exercises.0.name', 'Supino')
            ->assertJsonCount(2, 'data.exercises.0.points')
            ->assertJsonPath('data.exercises.0.points.0.date', '2026-12-07')
            ->assertJsonPath('data.exercises.0.points.1.date', '2026-12-14');

        $dia14 = $resp->json('data.exercises.0.points.1');
        $this->assertEquals(32.5, $dia14['max_load_kg']);
        $this->assertSame(8, $dia14['reps_at_max_load']);          // empate em 32,5: vale a de mais reps
        $this->assertEquals(41.2, $dia14['e1rm']);                   // 32,5 × (1 + 8/30) = 41,17
        $this->assertEquals(32.5 * 8 + 32.5 * 7 + 30 * 9, $dia14['volume_kg']);
        $this->assertSame(24, $dia14['total_reps']);
        $this->assertSame(3, $dia14['sets']);
    }

    public function test_peso_do_corpo_tem_reps_mas_nao_carga_nem_1rm(): void
    {
        $dayId = $this->salvarPlano('Plano')['days'][0]['id'];
        $this->treinar($dayId, '2026-12-07', 1, [[null, 15], [null, 12]]);

        $ponto = $this->getJson('/api/progress')->json('data.exercises.1.points.0');

        $this->assertNull($ponto['max_load_kg']);
        $this->assertNull($ponto['e1rm']);
        $this->assertNull($ponto['volume_kg']);
        $this->assertSame(27, $ponto['total_reps']);
    }

    public function test_1rm_ignora_series_com_mais_de_12_reps(): void
    {
        $dayId = $this->salvarPlano('Plano')['days'][0]['id'];
        $this->treinar($dayId, '2026-12-07', 0, [[20, 20]]); // 20 reps: fora da faixa da fórmula

        $ponto = $this->getJson('/api/progress')->json('data.exercises.0.points.0');

        $this->assertEquals(20, $ponto['max_load_kg']);
        $this->assertNull($ponto['e1rm']);
    }

    public function test_mostra_so_o_plano_em_uso(): void
    {
        $primeiro = $this->salvarPlano('Em uso');
        $this->salvarPlano('Outro');
        $this->treinar($primeiro['days'][0]['id'], '2026-12-07', 0, [[30, 10]]);

        $this->getJson('/api/progress')
            ->assertJsonPath('data.plan.title', 'Em uso')
            ->assertJsonCount(2, 'data.exercises')
            ->assertJsonCount(1, 'data.exercises.0.points')
            ->assertJsonCount(0, 'data.exercises.1.points');
    }
}
