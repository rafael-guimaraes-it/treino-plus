<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class PlanReviewTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private array $plano;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'chave-de-teste']);
        Http::preventStrayRequests();

        $this->plano = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa',
            'titulo' => 'Plano',
            'dias' => [
                ['dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito', 'exercicios' => [
                    ['nome' => 'Supino reto', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
                ]],
                ['dia_semana' => 2, 'nome' => 'Dia B', 'foco' => 'Peito e ombros', 'exercicios' => [
                    ['nome' => 'Desenvolvimento', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
                ]],
            ],
        ])->json('data');
    }

    /** Rascunho: o aluno adicionou um supino com halteres ao Dia A. */
    private function rascunho(): array
    {
        return ['titulo' => 'Plano', 'dias' => [
            ['id' => $this->plano['dias'][0]['id'], 'dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito', 'exercicios' => [
                ['id' => $this->plano['dias'][0]['exercicios'][0]['id'], 'nome' => 'Supino reto', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
                ['nome' => 'Supino com halteres', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
            ]],
            ['id' => $this->plano['dias'][1]['id'], 'dia_semana' => 2, 'nome' => 'Dia B', 'foco' => 'Peito e ombros', 'exercicios' => [
                ['id' => $this->plano['dias'][1]['exercicios'][0]['id'], 'nome' => 'Desenvolvimento', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
            ]],
        ]];
    }

    private function fakeIa(array $resposta, int $status = 200): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($resposta)]]]]],
        ], $status)]);
    }

    public function test_devolve_a_opiniao_da_ia(): void
    {
        $this->fakeIa(['resumo' => 'Você dobrou o trabalho de peito no Dia A.', 'observacoes' => [
            ['tipo' => 'redundancia', 'nivel' => 'atencao', 'mensagem' => 'Supino com halteres repete o supino reto.', 'dia' => 'Dia A'],
            ['tipo' => 'recuperacao', 'nivel' => 'atencao', 'mensagem' => 'Peito na segunda e na terça.', 'dia' => null],
        ]]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertOk()
            ->assertJsonPath('resumo', 'Você dobrou o trabalho de peito no Dia A.')
            ->assertJsonPath('observacoes.0.tipo', 'redundancia')
            ->assertJsonPath('observacoes.1.dia', null);
    }

    public function test_o_prompt_leva_antes_depois_e_fatos_calculados(): void
    {
        $this->fakeIa(['resumo' => 'ok', 'observacoes' => []]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())->assertOk();

        Http::assertSent(function (Request $r) {
            $p = $r['contents'][0]['parts'][0]['text'];

            return str_contains($p, '"plano_antes"')
                && str_contains($p, 'Supino com halteres: 4x8-12') // só existe no "depois"
                && str_contains($p, '"series_na_semana": 12')
                && str_contains($p, 'Dia A (Peito) e Dia B (Peito e ombros)'); // dias seguidos
        });
    }

    public function test_corrige_ou_descarta_itens_fora_do_formato(): void
    {
        $this->fakeIa(['resumo' => 'x', 'observacoes' => [
            ['tipo' => 'inventado', 'nivel' => 'urgentissimo', 'mensagem' => 'Válida, mas com tipo e nível fora da lista.'],
            ['tipo' => 'volume', 'nivel' => 'dica'], // sem mensagem: descartada
            'texto solto', // nem é objeto: descartado
        ]]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertOk()
            ->assertJsonCount(1, 'observacoes')
            ->assertJsonPath('observacoes.0.tipo', 'outro')
            ->assertJsonPath('observacoes.0.nivel', 'dica');
    }

    public function test_nao_grava_nada(): void
    {
        $this->fakeIa(['resumo' => 'ok', 'observacoes' => []]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())->assertOk();

        $this->assertDatabaseMissing('plan_exercises', ['name' => 'Supino com halteres']);
        $this->assertDatabaseHas('workout_plans', ['id' => $this->plano['id'], 'version' => 1]);
    }

    public function test_falha_da_ia_responde_502_sem_bloquear_a_edicao(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('quota', 429)]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertStatus(502)
            ->assertJson(['error' => 'A IA não conseguiu opinar agora. Você pode salvar mesmo assim.']);
    }

    public function test_rascunho_invalido_nem_chama_a_ia(): void
    {
        Http::fake();
        $r = $this->rascunho();
        $r['dias'][0]['exercicios'] = [];

        $this->postJson("/api/plans/{$this->plano['id']}/review", $r)->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_outro_usuario_nao_pede_opiniao_sobre_o_meu_plano(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())->assertNotFound();
        Http::assertNothingSent();
    }
}
