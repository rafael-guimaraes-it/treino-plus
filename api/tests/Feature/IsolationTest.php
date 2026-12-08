<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * O teste mais importante do login: um usuário NÃO acessa os dados de outro,
 * nem trocando o id na URL (a falha clássica chamada IDOR). Em todas as rotas
 * a resposta é 404, como se o recurso não existisse, e nada muda no banco.
 */
class IsolationTest extends TestCase
{
    use RefreshDatabase;

    private array $daAna;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // Ana tem um plano, uma sessão e uma série registrada.
        $ana = User::factory()->create();
        $this->actingAs($ana);

        $plano = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa',
            'titulo' => 'Plano da Ana',
            'dias' => [['dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito', 'exercicios' => [
                ['nome' => 'Supino', 'series' => 3, 'repeticoes' => '8-12', 'descanso' => '60s'],
            ]]],
        ])->json('data');
        $sessao = $this->postJson("/api/plan-days/{$plano['dias'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $exercicio = $sessao['exercicios'][0]['id'];
        $this->putJson("/api/sessions/{$sessao['id']}/exercises/{$exercicio}/sets/1", ['carga_kg' => 30, 'reps' => 10]);

        $this->daAna = ['plano' => $plano['id'], 'dia' => $plano['dias'][0]['id'], 'sessao' => $sessao['id'], 'exercicio' => $exercicio];

        // Agora quem está logado é o Bruno.
        $this->actingAs(User::factory()->create());
    }

    public function test_listagem_e_progresso_nao_mostram_dados_de_outro_usuario(): void
    {
        $this->getJson('/api/plans')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/progress')->assertOk()->assertJson(['plano' => null, 'exercicios' => []]);
    }

    public function test_nenhuma_rota_acessa_dados_de_outro_usuario_pelo_id(): void
    {
        ['plano' => $p, 'dia' => $d, 'sessao' => $s, 'exercicio' => $e] = $this->daAna;

        foreach ([
            ['GET', "/api/plans/{$p}", []],
            ['DELETE', "/api/plans/{$p}", []],
            ['POST', "/api/plans/{$p}/activate", []],
            ['POST', "/api/plan-days/{$d}/sessions", ['date' => '2026-12-14']],
            ['GET', "/api/sessions/{$s}", []],
            ['PATCH', "/api/sessions/{$s}/exercises/{$e}", ['feito' => true]],
            ['PUT', "/api/sessions/{$s}/exercises/{$e}/sets/1", ['carga_kg' => 999, 'reps' => 1]],
            ['DELETE', "/api/sessions/{$s}/exercises/{$e}/sets/1", []],
            ['POST', "/api/sessions/{$s}/suggestions", []],
        ] as [$metodo, $url, $corpo]) {
            $this->json($metodo, $url, $corpo)->assertNotFound();
        }

        // E nada mudou no banco.
        $this->assertNotNull(WorkoutPlan::find($p));
        $this->assertDatabaseHas('session_sets', ['session_exercise_id' => $e, 'set_number' => 1, 'load_kg' => 30]);
        $this->assertDatabaseHas('session_exercises', ['id' => $e, 'done' => false]);
        $this->assertDatabaseCount('workout_sessions', 1);
    }

    public function test_nao_da_para_criar_plano_em_nome_de_outro_usuario(): void
    {
        $ana = WorkoutPlan::find($this->daAna['plano'])->user_id;

        $id = $this->postJson('/api/plans', [
            'user_id' => $ana, // campo "malicioso": deve ser ignorado
            'goal' => 'forca', 'level' => 'iniciante', 'equipment' => 'halteres', 'titulo' => 'Do Bruno',
            'dias' => [['dia_semana' => 2, 'nome' => 'A', 'foco' => 'x', 'exercicios' => [
                ['nome' => 'Rosca', 'series' => 3, 'repeticoes' => '10', 'descanso' => '45s'],
            ]]],
        ])->assertCreated()->json('data.id');

        $this->assertNotSame($ana, WorkoutPlan::find($id)->user_id);
        $this->assertSame(auth()->id(), WorkoutPlan::find($id)->user_id);
    }
}
