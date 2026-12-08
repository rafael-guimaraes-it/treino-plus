<?php

namespace Tests\Feature;

use App\Models\WorkoutSession;
use App\Services\Achievements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class AchievementsTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private int $dayId;

    protected function setUp(): void
    {
        parent::setUp();

        // Plano de UM dia por semana (segunda): a meta semanal é 1 treino.
        $this->dayId = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa',
            'title' => 'Plano',
            'days' => [[
                'weekday' => 1, 'name' => 'Dia A', 'focus' => 'Peito',
                'exercises' => [
                    ['name' => 'Supino', 'sets' => 2, 'reps' => '8-12', 'rest' => '60s'],
                    ['name' => 'Flexão', 'sets' => 1, 'reps' => '15', 'rest' => '45s'],
                ],
            ]],
        ])->json('data.days.0.id');
    }

    /**
     * Treina numa data. $supino = [[kg, reps], ...]; $flexao = reps (ou null para pular).
     * Devolve a resposta (JSON) da última série salva e o id da sessão.
     */
    private function treinar(string $data, array $supino, ?int $flexao = null): array
    {
        $s = $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => $data])->json('data');
        [$supinoId, $flexaoId] = array_column($s['exercises'], 'id');

        $ultima = null;
        foreach ($supino as $i => [$kg, $reps]) {
            $ultima = $this->putJson("/api/sessions/{$s['id']}/exercises/{$supinoId}/sets/".($i + 1), ['load_kg' => $kg, 'reps' => $reps])->json('data');
        }
        if ($flexao !== null) {
            $this->putJson("/api/sessions/{$s['id']}/exercises/{$flexaoId}/sets/1", ['load_kg' => null, 'reps' => $flexao]);
        }

        return ['supino' => $ultima, 'sessao' => $s['id']];
    }

    public function test_primeiro_treino_nao_e_recorde(): void
    {
        $r = $this->treinar('2026-11-02', [[30, 10], [30, 10]]);

        $this->assertNull($r['supino']['record']);
    }

    public function test_maior_carga_que_o_historico_e_recorde_de_carga(): void
    {
        $this->treinar('2026-11-02', [[30, 10], [30, 10]]);
        $r = $this->treinar('2026-11-09', [[32.5, 8], [30, 10]]);

        // assertEquals: no JSON, 30.0 chega como 30
        $this->assertEquals(['type' => 'carga', 'value' => 32.5, 'previous' => 30], $r['supino']['record']);
    }

    public function test_mais_reps_com_a_mesma_carga_e_recorde_de_1rm(): void
    {
        $this->treinar('2026-11-02', [[30, 8], [30, 8]]);
        $r = $this->treinar('2026-11-09', [[30, 10], [30, 9]]);

        $this->assertSame('1rm', $r['supino']['record']['type']);
        $this->assertEquals(40.0, $r['supino']['record']['value']);    // 30 × (1 + 10/30)
        $this->assertEquals(38.0, $r['supino']['record']['previous']); // 30 × (1 + 8/30)
    }

    public function test_repetir_a_marca_nao_e_recorde(): void
    {
        $this->treinar('2026-11-02', [[30, 10], [30, 10]]);
        $r = $this->treinar('2026-11-09', [[30, 10], [30, 9]]);

        $this->assertNull($r['supino']['record']);
    }

    public function test_peso_do_corpo_mais_reps_e_recorde_de_reps(): void
    {
        $this->treinar('2026-11-02', [[30, 10]], 12);
        $s = $this->treinar('2026-11-09', [[30, 10]], 15)['sessao'];

        $this->getJson("/api/sessions/{$s}")
            ->assertJsonPath('data.exercises.1.record', ['type' => 'reps', 'value' => 15, 'previous' => 12]);
    }

    public function test_topo_da_faixa_em_todas_as_series_fica_pronto_pra_subir(): void
    {
        $r = $this->treinar('2026-11-02', [[30, 12]]);
        $this->assertNull($r['supino']['ready_to_progress']); // 1 de 2 séries: ainda não

        $r = $this->treinar('2026-11-02', [[30, 12], [30, 12]]);
        $this->assertEquals(['load_kg' => 33], $r['supino']['ready_to_progress']);
    }

    public function test_resumo_so_aparece_com_o_treino_concluido(): void
    {
        $this->treinar('2026-11-02', [[30, 10], [30, 10]], 12);
        $s = $this->treinar('2026-11-09', [[32.5, 10], [32.5, 9]])['sessao'];

        $this->getJson("/api/sessions/{$s}")->assertJsonPath('data.summary', null); // flexão pendente

        $flexao = $this->getJson("/api/sessions/{$s}")->json('data.exercises.1.id');
        $this->putJson("/api/sessions/{$s}/exercises/{$flexao}/sets/1", ['load_kg' => null, 'reps' => 15]);

        $resumo = $this->getJson("/api/sessions/{$s}")->json('data.summary');

        $this->assertEquals(32.5 * 10 + 32.5 * 9, $resumo['volume_kg']);
        $this->assertSame(3, $resumo['sets']);
        $this->assertSame(10 + 9 + 15, $resumo['reps']);
        $this->assertSame(3, $resumo['volume_vs_previous_pct']); // 617,5 kg hoje vs 600 kg na semana anterior
        $this->assertCount(2, $resumo['records']); // carga no supino + reps na flexão
        $this->assertSame('Supino', $resumo['records'][0]['exercise']);
    }

    public function test_sequencia_conta_semanas_cumpridas_seguidas(): void
    {
        // Plano de 1 dia/semana. Semanas de 26/10, 02/11, 09/11 treinadas; 19/10 também,
        // mas a de 12/10 não — e a de 16/11 ainda não (o treino de hoje é dia 16).
        foreach (['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'] as $d) {
            $this->treinar($d, [[30, 10], [30, 10]], 15);
        }
        $this->treinar('2026-10-05', [[30, 10], [30, 10]], 15); // antes do vão de 12/10

        $hoje = $this->treinar('2026-11-16', [[30, 10], [30, 10]], 15)['sessao'];

        // A semana de hoje agora está cumprida: 19/10 → 16/11 = 5 semanas seguidas.
        $this->getJson("/api/sessions/{$hoje}")->assertJsonPath('data.summary.week_streak', 5);
    }

    public function test_semana_em_andamento_nao_quebra_a_sequencia(): void
    {
        foreach (['2026-10-26', '2026-11-02'] as $d) {
            $this->treinar($d, [[30, 10], [30, 10]], 15);
        }

        // Sessão aberta em 09/11, ainda sem nada registrado: a semana está em andamento.
        $s = $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => '2026-11-09'])->json('data.id');

        $this->assertSame(2, app(Achievements::class)->weekStreak(WorkoutSession::find($s)));
    }
}
