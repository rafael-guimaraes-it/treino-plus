<?php

namespace Tests\Feature;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use App\Exceptions\Ai\AiInvalidResponse;
use App\Services\PlanGenerator;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** O serviço direto, sem passar por rota nem login: só a geração e a conferência da resposta. */
class PlanGeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'chave-de-teste']);
        Http::preventStrayRequests();
    }

    private function iaResponde(array $plano): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($plano)]]]]],
        ])]);
    }

    private function dia(string $nome, mixed $reps = '8-12'): array
    {
        return ['name' => $nome, 'focus' => 'Peito', 'exercises' => [['name' => 'Supino', 'sets' => 3, 'reps' => $reps, 'rest' => 60]]];
    }

    public function test_dias_da_semana_saem_em_ordem_e_numeros_viram_texto(): void
    {
        $this->iaResponde(['title' => 'Plano', 'days' => [$this->dia('A', 10), $this->dia('B')]]);

        // Dias fora de ordem: o serviço ordena antes de associar.
        $plano = app(PlanGenerator::class)->generate(Goal::Strength, Level::Beginner, Equipment::Dumbbells, [5, 1]);

        $this->assertSame([1, 5], array_column($plano['days'], 'weekday'));
        $this->assertSame('10', $plano['days'][0]['exercises'][0]['reps']); // 10 → "10"
        $this->assertSame('60', $plano['days'][0]['exercises'][0]['rest']);
    }

    public function test_prompt_leva_o_texto_das_opcoes_e_os_dias(): void
    {
        $this->iaResponde(['title' => 'Plano', 'days' => [$this->dia('A')]]);

        app(PlanGenerator::class)->generate(Goal::FatLoss, Level::Advanced, Equipment::Bodyweight, [3]);

        Http::assertSent(function ($req) {
            $prompt = $req['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, 'Emagrecimento') && str_contains($prompt, 'Avançado')
                && str_contains($prompt, 'Casa, sem equipamento') && str_contains($prompt, 'quarta (1 dias)');
        });
    }

    public function test_quantidade_de_dias_diferente_do_pedido_e_resposta_invalida(): void
    {
        $this->iaResponde(['title' => 'Plano', 'days' => [$this->dia('A')]]);

        $this->expectException(AiInvalidResponse::class);

        app(PlanGenerator::class)->generate(Goal::Hypertrophy, Level::Beginner, Equipment::FullGym, [1, 3, 5]);
    }
}
