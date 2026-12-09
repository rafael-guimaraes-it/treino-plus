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
            'goal' => 'hypertrophy', 'level' => 'beginner', 'equipment' => 'full_gym',
            'title' => 'Plano',
            'days' => [
                ['weekday' => 1, 'name' => 'Dia A', 'focus' => 'Peito', 'exercises' => [
                    ['name' => 'Supino reto', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
                ]],
                ['weekday' => 2, 'name' => 'Dia B', 'focus' => 'Peito e ombros', 'exercises' => [
                    ['name' => 'Desenvolvimento', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
                ]],
            ],
        ])->json('data');
    }

    /** Rascunho: o aluno adicionou um supino com halteres ao Dia A. */
    private function rascunho(): array
    {
        return ['title' => 'Plano', 'days' => [
            ['id' => $this->plano['days'][0]['id'], 'weekday' => 1, 'name' => 'Dia A', 'focus' => 'Peito', 'exercises' => [
                ['id' => $this->plano['days'][0]['exercises'][0]['id'], 'name' => 'Supino reto', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
                ['name' => 'Supino com halteres', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
            ]],
            ['id' => $this->plano['days'][1]['id'], 'weekday' => 2, 'name' => 'Dia B', 'focus' => 'Peito e ombros', 'exercises' => [
                ['id' => $this->plano['days'][1]['exercises'][0]['id'], 'name' => 'Desenvolvimento', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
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
        $this->fakeIa(['summary' => 'Você dobrou o trabalho de peito no Dia A.', 'notes' => [
            ['type' => 'redundancy', 'level' => 'warning', 'message' => 'Supino com halteres repete o supino reto.', 'day' => 'Dia A'],
            ['type' => 'recovery', 'level' => 'warning', 'message' => 'Peito na segunda e na terça.', 'day' => null],
        ]]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertOk()
            ->assertJsonPath('data.summary', 'Você dobrou o trabalho de peito no Dia A.')
            ->assertJsonPath('data.notes.0.type', 'redundancy')
            ->assertJsonPath('data.notes.1.day', null);
    }

    public function test_o_prompt_leva_antes_depois_e_fatos_calculados(): void
    {
        $this->fakeIa(['summary' => 'ok', 'notes' => []]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())->assertOk();

        Http::assertSent(function (Request $r) {
            $p = $r['contents'][0]['parts'][0]['text'];

            return str_contains($p, '"plan_before"')
                && str_contains($p, 'Supino com halteres: 4x8-12') // só existe no "depois"
                && str_contains($p, '"sets_per_week": 12')
                && str_contains($p, 'Dia A (Peito) e Dia B (Peito e ombros)'); // dias seguidos
        });
    }

    public function test_corrige_ou_descarta_itens_fora_do_formato(): void
    {
        $this->fakeIa(['summary' => 'x', 'notes' => [
            ['type' => 'inventado', 'level' => 'urgentissimo', 'message' => 'Válida, mas com tipo e nível fora da lista.'],
            ['type' => 'volume', 'level' => 'tip'], // sem mensagem: descartada
            'texto solto', // nem é objeto: descartado
        ]]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertOk()
            ->assertJsonCount(1, 'data.notes')
            ->assertJsonPath('data.notes.0.type', 'other')
            ->assertJsonPath('data.notes.0.level', 'tip');
    }

    public function test_nao_grava_nada(): void
    {
        $this->fakeIa(['summary' => 'ok', 'notes' => []]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())->assertOk();

        $this->assertDatabaseMissing('plan_exercises', ['name' => 'Supino com halteres']);
        $this->assertDatabaseHas('workout_plans', ['id' => $this->plano['id'], 'version' => 1]);
    }

    public function test_falha_da_ia_diz_o_motivo_sem_bloquear_a_edicao(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('quota', 429)]);

        $this->postJson("/api/plans/{$this->plano['id']}/review", $this->rascunho())
            ->assertStatus(503)
            ->assertJson(['message' => 'A IA atingiu o limite de uso por agora. Tente de novo mais tarde. Você pode salvar mesmo assim.']);
    }

    public function test_rascunho_invalido_nem_chama_a_ia(): void
    {
        Http::fake();
        $r = $this->rascunho();
        $r['days'][0]['exercises'] = [];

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
