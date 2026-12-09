<?php

namespace Tests\Feature;

use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

/**
 * Cada falha da IA tem a sua mensagem, o seu status e o seu nível de log.
 * E um bug do nosso código NÃO pode se disfarçar de "a IA falhou".
 */
class AiErrorsTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'chave-de-teste']);
        Http::preventStrayRequests();
    }

    private function gerar()
    {
        return $this->postJson('/api/plan/generate', [
            'goal' => 'hypertrophy', 'level' => 'beginner', 'equipment' => 'full_gym', 'weekdays' => [1],
        ]);
    }

    public function test_chave_invalida_e_erro_de_configuracao_e_vai_para_o_log_como_erro(): void
    {
        Log::spy();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('API key not valid', 400)]);

        $this->gerar()
            ->assertStatus(503)
            ->assertExactJson(['message' => 'A IA não está disponível neste servidor no momento.']);

        // O detalhe técnico (o corpo do Gemini) vai só para o log, com nível "error".
        Log::shouldHaveReceived('log')
            ->with('error', Mockery::on(fn ($msg) => str_contains($msg, 'AiMisconfigured') && str_contains($msg, 'API key not valid')));
    }

    public function test_sem_chave_no_env_nem_tenta_chamar(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();

        $this->gerar()->assertStatus(503)->assertJson(['message' => 'A IA não está disponível neste servidor no momento.']);

        Http::assertNothingSent();
    }

    public function test_timeout_e_ia_indisponivel(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->gerar()
            ->assertStatus(503)
            ->assertExactJson(['message' => 'A IA está indisponível agora. Tente de novo em alguns minutos.']);
    }

    public function test_json_que_nao_e_objeto_e_resposta_invalida(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '"só um texto"']]]]],
        ])]);

        $this->gerar()->assertStatus(502);
    }

    public function test_bug_no_nosso_codigo_nao_vira_mensagem_de_ia(): void
    {
        // Simula um erro de programação dentro do fluxo da IA.
        $this->mock(GeminiService::class)
            ->shouldReceive('generateJson')
            ->andThrow(new \TypeError('bug de verdade'));

        $resposta = $this->gerar()->assertStatus(500);

        $this->assertStringNotContainsString('IA', (string) $resposta->json('message'));
    }
}
