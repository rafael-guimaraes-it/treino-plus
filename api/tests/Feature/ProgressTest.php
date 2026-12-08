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
            'goal' => 'hipertrofia',
            'level' => 'iniciante',
            'equipment' => 'academia_completa',
            'titulo' => $titulo,
            'dias' => [[
                'dia_semana' => 1,
                'nome' => 'Dia A',
                'foco' => 'Peito',
                'exercicios' => [
                    ['nome' => 'Supino', 'series' => 3, 'repeticoes' => '8-12', 'descanso' => '60s'],
                    ['nome' => 'Flexão', 'series' => 2, 'repeticoes' => '15', 'descanso' => '45s'],
                ],
            ]],
        ])->json('data');
    }

    /** Registra séries [[kg, reps], ...] de um exercício (índice no dia) numa data. */
    private function treinar(int $dayId, string $data, int $exIndex, array $series): void
    {
        $s = $this->postJson("/api/plan-days/{$dayId}/sessions", ['date' => $data])->json('data');
        $exId = $s['exercicios'][$exIndex]['id'];
        foreach ($series as $i => [$kg, $reps]) {
            $this->putJson("/api/sessions/{$s['id']}/exercises/{$exId}/sets/".($i + 1), ['carga_kg' => $kg, 'reps' => $reps]);
        }
    }

    public function test_sem_plano_ativo_responde_vazio(): void
    {
        $this->getJson('/api/progress')
            ->assertOk()
            ->assertJson(['plano' => null, 'exercicios' => []]);
    }

    public function test_calcula_um_ponto_por_treino_em_ordem_de_data(): void
    {
        $dayId = $this->salvarPlano('Plano')['dias'][0]['id'];

        // Registrado fora de ordem de propósito.
        $this->treinar($dayId, '2026-12-14', 0, [[32.5, 8], [32.5, 7], [30, 9]]);
        $this->treinar($dayId, '2026-12-07', 0, [[30, 10], [30, 9], [30, 8]]);

        $resp = $this->getJson('/api/progress')->assertOk()
            ->assertJsonPath('exercicios.0.nome', 'Supino')
            ->assertJsonCount(2, 'exercicios.0.pontos')
            ->assertJsonPath('exercicios.0.pontos.0.data', '2026-12-07')
            ->assertJsonPath('exercicios.0.pontos.1.data', '2026-12-14');

        $dia14 = $resp->json('exercicios.0.pontos.1');
        $this->assertEquals(32.5, $dia14['carga_max']);
        $this->assertSame(8, $dia14['reps_na_carga_max']);          // empate em 32,5: vale a de mais reps
        $this->assertEquals(41.2, $dia14['e1rm']);                   // 32,5 × (1 + 8/30) = 41,17
        $this->assertEquals(32.5 * 8 + 32.5 * 7 + 30 * 9, $dia14['volume_kg']);
        $this->assertSame(24, $dia14['reps_total']);
        $this->assertSame(3, $dia14['series']);
    }

    public function test_peso_do_corpo_tem_reps_mas_nao_carga_nem_1rm(): void
    {
        $dayId = $this->salvarPlano('Plano')['dias'][0]['id'];
        $this->treinar($dayId, '2026-12-07', 1, [[null, 15], [null, 12]]);

        $ponto = $this->getJson('/api/progress')->json('exercicios.1.pontos.0');

        $this->assertNull($ponto['carga_max']);
        $this->assertNull($ponto['e1rm']);
        $this->assertNull($ponto['volume_kg']);
        $this->assertSame(27, $ponto['reps_total']);
    }

    public function test_1rm_ignora_series_com_mais_de_12_reps(): void
    {
        $dayId = $this->salvarPlano('Plano')['dias'][0]['id'];
        $this->treinar($dayId, '2026-12-07', 0, [[20, 20]]); // 20 reps: fora da faixa da fórmula

        $ponto = $this->getJson('/api/progress')->json('exercicios.0.pontos.0');

        $this->assertEquals(20, $ponto['carga_max']);
        $this->assertNull($ponto['e1rm']);
    }

    public function test_mostra_so_o_plano_em_uso(): void
    {
        $primeiro = $this->salvarPlano('Em uso');
        $this->salvarPlano('Outro');
        $this->treinar($primeiro['dias'][0]['id'], '2026-12-07', 0, [[30, 10]]);

        $this->getJson('/api/progress')
            ->assertJsonPath('plano.titulo', 'Em uso')
            ->assertJsonCount(2, 'exercicios')
            ->assertJsonCount(1, 'exercicios.0.pontos')
            ->assertJsonCount(0, 'exercicios.1.pontos');
    }
}
