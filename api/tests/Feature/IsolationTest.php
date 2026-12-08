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
            'goal' => 'hypertrophy', 'level' => 'beginner', 'equipment' => 'full_gym',
            'title' => 'Plano da Ana',
            'days' => [['weekday' => 1, 'name' => 'Dia A', 'focus' => 'Peito', 'exercises' => [
                ['name' => 'Supino', 'sets' => 3, 'reps' => '8-12', 'rest' => '60s'],
            ]]],
        ])->json('data');
        $sessao = $this->postJson("/api/plan-days/{$plano['days'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $exercicio = $sessao['exercises'][0]['id'];
        $this->putJson("/api/sessions/{$sessao['id']}/exercises/{$exercicio}/sets/1", ['load_kg' => 30, 'reps' => 10]);

        $this->daAna = ['plano' => $plano['id'], 'dia' => $plano['days'][0]['id'], 'sessao' => $sessao['id'], 'exercise' => $exercicio];

        // Agora quem está logado é o Bruno.
        $this->actingAs(User::factory()->create());
    }

    public function test_listagem_e_progresso_nao_mostram_dados_de_outro_usuario(): void
    {
        $this->getJson('/api/plans')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/progress')->assertOk()->assertJson(['data' => ['plan' => null, 'exercises' => []]]);
    }

    public function test_nenhuma_rota_acessa_dados_de_outro_usuario_pelo_id(): void
    {
        ['plano' => $p, 'dia' => $d, 'sessao' => $s, 'exercise' => $e] = $this->daAna;

        foreach ([
            ['GET', "/api/plans/{$p}", []],
            ['DELETE', "/api/plans/{$p}", []],
            ['POST', "/api/plans/{$p}/activate", []],
            ['POST', "/api/plan-days/{$d}/sessions", ['date' => '2026-12-14']],
            ['GET', "/api/sessions/{$s}", []],
            ['PATCH', "/api/sessions/{$s}/exercises/{$e}", ['done' => true]],
            ['PUT', "/api/sessions/{$s}/exercises/{$e}/sets/1", ['load_kg' => 999, 'reps' => 1]],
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
            'goal' => 'strength', 'level' => 'beginner', 'equipment' => 'dumbbells', 'title' => 'Do Bruno',
            'days' => [['weekday' => 2, 'name' => 'A', 'focus' => 'x', 'exercises' => [
                ['name' => 'Rosca', 'sets' => 3, 'reps' => '10', 'rest' => '45s'],
            ]]],
        ])->assertCreated()->json('data.id');

        $this->assertNotSame($ana, WorkoutPlan::find($id)->user_id);
        $this->assertSame(auth()->id(), WorkoutPlan::find($id)->user_id);
    }
}
