<?php

namespace Tests\Feature;

use App\Models\WorkoutPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

/**
 * Testes do fluxo de planos.
 *
 * Nenhum teste chama o Gemini de verdade: Http::fake() intercepta as requisições
 * e devolve respostas montadas aqui. Zero cota gasta, e dá pra simular cenários
 * difíceis de reproduzir na mão (IA devolvendo formato errado, cota estourada...).
 *
 * RefreshDatabase + DB_DATABASE=:memory: (phpunit.xml) = banco em memória,
 * recriado a cada teste. O database.sqlite de desenvolvimento nunca é tocado.
 */
class PlanTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'chave-de-teste']);

        // Rede de segurança: se algum teste esquecer o fake, falha em vez de
        // fazer uma requisição real (e gastar cota).
        Http::preventStrayRequests();
    }

    // ---------- helpers ----------

    private function planoDaIa(int $dias): array
    {
        return [
            'titulo' => 'Plano de teste',
            'dias' => array_map(fn ($i) => [
                'nome' => "Dia {$i}",
                'foco' => 'Peito',
                'exercicios' => [
                    ['nome' => 'Supino', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '60s'],
                ],
            ], range(1, $dias)),
        ];
    }

    /** Simula a resposta do Gemini embrulhando o plano no formato real da API. */
    private function fakeGemini(array $plano, int $status = 200): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($plano)]]]]],
            ], $status),
        ]);
    }

    private function params(): array
    {
        return ['goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa'];
    }

    private function planoParaSalvar(): array
    {
        $plano = $this->planoDaIa(2);
        $plano['dias'][0]['dia_semana'] = 1;
        $plano['dias'][1]['dia_semana'] = 4;

        return [...$this->params(), ...$plano];
    }

    // ---------- gerar ----------

    public function test_gera_plano_e_associa_os_dias_da_semana_em_ordem(): void
    {
        $this->fakeGemini($this->planoDaIa(3));

        // Dias fora de ordem de propósito: o back deve ordenar.
        $resp = $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [5, 1, 3]]);

        $resp->assertOk()
            ->assertJsonPath('dias.0.dia_semana', 1)
            ->assertJsonPath('dias.1.dia_semana', 3)
            ->assertJsonPath('dias.2.dia_semana', 5);

        // O prompt enviado à IA cita os dias escolhidos.
        Http::assertSent(fn (Request $r) => str_contains(
            $r['contents'][0]['parts'][0]['text'], 'segunda, quarta, sexta'
        ));

        // Gerar NÃO grava no banco — quem decide é o botão Salvar.
        $this->assertDatabaseCount('workout_plans', 0);
    }

    public function test_entrada_invalida_nao_chega_a_chamar_a_ia(): void
    {
        Http::fake();

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('weekdays');

        Http::assertNothingSent();
    }

    public function test_rejeita_resposta_da_ia_com_quantidade_errada_de_dias(): void
    {
        $this->fakeGemini($this->planoDaIa(2)); // pediu 3, veio 2

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [1, 3, 5]])
            ->assertStatus(502);
    }

    public function test_rejeita_resposta_da_ia_fora_do_formato(): void
    {
        $plano = $this->planoDaIa(1);
        unset($plano['dias'][0]['exercicios']);
        $this->fakeGemini($plano);

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [1]])
            ->assertStatus(502);
    }

    public function test_corrige_repeticoes_numericas_vindas_da_ia(): void
    {
        $plano = $this->planoDaIa(1);
        $plano['dias'][0]['exercicios'][0]['repeticoes'] = 10; // número em vez de texto
        $this->fakeGemini($plano);

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [2]])
            ->assertOk()
            ->assertJsonPath('dias.0.exercicios.0.repeticoes', '10');
    }

    public function test_nao_repete_a_chamada_quando_a_cota_estoura_429(): void
    {
        $this->fakeGemini([], 429);

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [1]])
            ->assertStatus(502)
            // Mensagem genérica: o corpo cru do Gemini não vaza para o cliente.
            ->assertJson(['error' => 'Não foi possível gerar o treino agora. Tente novamente.']);

        Http::assertSentCount(1); // sem retry em 429
    }

    public function test_tenta_de_novo_uma_vez_quando_o_gemini_esta_sobrecarregado_503(): void
    {
        Sleep::fake(); // pula os 2s de espera, mas registra que ela aconteceu

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push('sobrecarregado', 503)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->planoDaIa(1))]]]]]]),
        ]);

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [1]])->assertOk();

        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_desiste_depois_de_dois_503_seguidos(): void
    {
        Sleep::fake();

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push('sobrecarregado', 503)
                ->push('sobrecarregado', 503),
        ]);

        $this->postJson('/api/plan/generate', [...$this->params(), 'weekdays' => [1]])->assertStatus(502);

        Http::assertSentCount(2); // 1 tentativa + 1 retry, e para
    }

    // ---------- salvar / listar / ver / excluir ----------

    public function test_salva_plano_com_dias_e_exercicios(): void
    {
        $resp = $this->postJson('/api/plans', $this->planoParaSalvar());

        $resp->assertCreated()
            ->assertJsonPath('data.titulo', 'Plano de teste')
            ->assertJsonPath('data.dias.1.dia_semana', 4)
            ->assertJsonPath('data.dias.0.exercicios.0.nome', 'Supino');

        $this->assertDatabaseCount('workout_plans', 1);
        $this->assertDatabaseCount('plan_days', 2);
        $this->assertDatabaseCount('plan_exercises', 2);
    }

    public function test_nao_salva_plano_adulterado(): void
    {
        $payload = $this->planoParaSalvar();
        $payload['dias'][0]['exercicios'][0]['series'] = 'muitas';

        $this->postJson('/api/plans', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('dias.0.exercicios.0.series');

        $this->assertDatabaseCount('workout_plans', 0);
    }

    public function test_nao_salva_dois_treinos_no_mesmo_dia_da_semana(): void
    {
        $payload = $this->planoParaSalvar();
        $payload['dias'][1]['dia_semana'] = 1; // duas segundas

        $this->postJson('/api/plans', $payload)->assertStatus(422);
    }

    public function test_lista_e_mostra_planos_salvos(): void
    {
        $id = $this->postJson('/api/plans', $this->planoParaSalvar())->json('data.id');

        $this->getJson('/api/plans')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id);

        $this->getJson("/api/plans/{$id}")
            ->assertOk()
            ->assertJsonPath('data.dias.0.exercicios.0.series', 4);
    }

    public function test_excluir_plano_apaga_dias_e_exercicios_junto(): void
    {
        $id = $this->postJson('/api/plans', $this->planoParaSalvar())->json('data.id');

        $this->deleteJson("/api/plans/{$id}")->assertNoContent();

        $this->assertNull(WorkoutPlan::find($id));
        $this->assertDatabaseCount('plan_days', 0);
        $this->assertDatabaseCount('plan_exercises', 0);
    }

    public function test_plano_inexistente_retorna_404(): void
    {
        $this->getJson('/api/plans/999')->assertNotFound();
    }
}
