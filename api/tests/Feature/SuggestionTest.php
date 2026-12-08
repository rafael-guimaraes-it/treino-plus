<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class SuggestionTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private int $dayId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'chave-de-teste']);
        Http::preventStrayRequests();

        $this->dayId = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa',
            'titulo' => 'Plano',
            'dias' => [[
                'dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito',
                'exercicios' => [
                    ['nome' => 'Supino', 'series' => 2, 'repeticoes' => '8-12', 'descanso' => '60s'],
                    ['nome' => 'Crucifixo', 'series' => 2, 'repeticoes' => '10-12', 'descanso' => '45s'],
                ],
            ]],
        ])->json('data.dias.0.id');
    }

    /** Treino passado (dia 7): supino 30×12 nas 2 séries; crucifixo 10×10. Devolve a sessão de hoje (dia 14). */
    private function sessaoComHistorico(): array
    {
        $s = $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => '2026-12-07'])->json('data');
        foreach ([[0, 30, 12], [0, 30, 12], [1, 10, 10], [1, 10, 10]] as $i => [$ex, $kg, $reps]) {
            $this->putJson("/api/sessions/{$s['id']}/exercises/{$s['exercicios'][$ex]['id']}/sets/".($i % 2 + 1), ['carga_kg' => $kg, 'reps' => $reps]);
        }

        return $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => '2026-12-14'])->json('data');
    }

    private function fakeIa(array $sugestoes, int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['sugestoes' => $sugestoes])]]]]],
        ], $status)]);
    }

    public function test_usa_a_sugestao_da_ia_quando_ela_respeita_os_limites(): void
    {
        $hoje = $this->sessaoComHistorico();
        [$supino, $cruci] = array_column($hoje['exercicios'], 'id');
        $this->fakeIa([
            ['id' => $supino, 'carga_kg' => 32.5, 'reps' => '8-10', 'motivo' => 'Subida um pouco menor: as reps caíram rápido.'],
            ['id' => $cruci, 'carga_kg' => 10, 'reps' => '10-12', 'motivo' => 'Mantenha e busque 12.'],
        ]);

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions")
            ->assertOk()
            ->assertJsonPath('data.exercicios.0.sugestao.carga_kg', 32.5)
            ->assertJsonPath('data.exercicios.0.sugestao.fonte', 'ia')
            ->assertJsonPath('data.exercicios.0.sugestao.motivo', 'Subida um pouco menor: as reps caíram rápido.');
    }

    public function test_descarta_salto_absurdo_da_ia_e_usa_a_regra(): void
    {
        $hoje = $this->sessaoComHistorico();
        [$supino, $cruci] = array_column($hoje['exercicios'], 'id');
        $this->fakeIa([
            ['id' => $supino, 'carga_kg' => 60, 'reps' => '8', 'motivo' => 'Dobre a carga!'], // +100%: fora do limite
            ['id' => $cruci, 'carga_kg' => 10, 'reps' => '10-12', 'motivo' => 'Mantenha.'],
        ]);

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions")
            ->assertJsonPath('data.exercicios.0.sugestao.carga_kg', 33)   // regra: 30 + ~10%
            ->assertJsonPath('data.exercicios.0.sugestao.fonte', 'regra')
            ->assertJsonPath('data.exercicios.1.sugestao.fonte', 'ia');   // o outro item era válido
    }

    public function test_cota_estourada_cai_toda_na_regra(): void
    {
        $hoje = $this->sessaoComHistorico();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('quota', 429)]);

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions")
            ->assertOk()
            ->assertJsonPath('data.exercicios.0.sugestao.carga_kg', 33)
            ->assertJsonPath('data.exercicios.0.sugestao.fonte', 'regra')
            ->assertJsonPath('data.exercicios.1.sugestao.carga_kg', 10)   // 10×10 em 10-12: mantém
            ->assertJsonPath('data.exercicios.1.sugestao.fonte', 'regra');
    }

    public function test_pedir_de_novo_nao_chama_a_ia_outra_vez(): void
    {
        $hoje = $this->sessaoComHistorico();
        $this->fakeIa([]);

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions")->assertOk();
        $this->postJson("/api/sessions/{$hoje['id']}/suggestions")->assertOk();
        $this->getJson("/api/sessions/{$hoje['id']}")->assertJsonPath('data.exercicios.0.sugestao.fonte', 'regra');

        Http::assertSentCount(1); // cota: uma chamada por sessão

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions", ['refazer' => true]);
        Http::assertSentCount(2); // só refaz quando pedido
    }

    public function test_primeiro_treino_nao_tem_sugestao_nem_chama_a_ia(): void
    {
        Http::fake();
        $s = $this->postJson("/api/plan-days/{$this->dayId}/sessions", ['date' => '2026-12-07'])->json('data');

        $this->postJson("/api/sessions/{$s['id']}/suggestions")
            ->assertOk()
            ->assertJsonPath('data.exercicios.0.sugestao', null);

        Http::assertNothingSent();
    }

    public function test_o_prompt_leva_o_historico_e_os_limites(): void
    {
        $hoje = $this->sessaoComHistorico();
        $this->fakeIa([]);

        $this->postJson("/api/sessions/{$hoje['id']}/suggestions");

        Http::assertSent(function ($req) {
            $prompt = $req['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, '"exercicio": "Supino"')
                && str_contains($prompt, '"limites_de_carga_kg"')
                && str_contains($prompt, '"sugestao_da_regra"');
        });
    }
}
