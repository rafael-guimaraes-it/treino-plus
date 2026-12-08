<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class PlanEditTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private array $plano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plano = $this->postJson('/api/plans', [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa',
            'title' => 'Plano original',
            'days' => [
                ['weekday' => 1, 'name' => 'Dia A', 'focus' => 'Peito', 'exercises' => [
                    ['name' => 'Supino', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
                    ['name' => 'Crucifixo', 'sets' => 3, 'reps' => '12', 'rest' => '60s'],
                ]],
                ['weekday' => 3, 'name' => 'Dia B', 'focus' => 'Costas', 'exercises' => [
                    ['name' => 'Remada', 'sets' => 4, 'reps' => '8-12', 'rest' => '90s'],
                ]],
            ],
        ])->json('data');
    }

    /** O plano como o editor manda: o que veio da API, com a versão. */
    private function rascunho(): array
    {
        return [
            'version' => $this->plano['version'],
            'title' => $this->plano['title'],
            'days' => array_map(fn ($d) => [
                'id' => $d['id'], 'weekday' => $d['weekday'], 'name' => $d['name'], 'focus' => $d['focus'],
                'exercises' => array_map(fn ($e) => array_intersect_key($e, array_flip(['id', 'name', 'sets', 'reps', 'rest'])), $d['exercises']),
            ], $this->plano['days']),
        ];
    }

    private function salvar(array $rascunho)
    {
        return $this->putJson("/api/plans/{$this->plano['id']}", $rascunho);
    }

    public function test_edita_no_lugar_mantendo_os_ids(): void
    {
        $r = $this->rascunho();
        $supinoId = $r['days'][0]['exercises'][0]['id'];
        $r['title'] = 'Plano editado';
        $r['days'][0]['exercises'][0]['name'] = 'Supino reto com barra'; // correção de nome
        $r['days'][0]['exercises'][0]['sets'] = 5;

        $this->salvar($r)->assertOk()
            ->assertJsonPath('data.title', 'Plano editado')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.days.0.exercises.0.id', $supinoId) // mesmo id
            ->assertJsonPath('data.days.0.exercises.0.name', 'Supino reto com barra')
            ->assertJsonPath('data.days.0.exercises.0.sets', 5);
    }

    public function test_editar_o_plano_preserva_o_historico_de_treinos(): void
    {
        // Treina o supino uma vez...
        $s = $this->postJson("/api/plan-days/{$this->plano['days'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $this->putJson("/api/sessions/{$s['id']}/exercises/{$s['exercises'][0]['id']}/sets/1", ['load_kg' => 30, 'reps' => 10]);

        // ...edita o plano (renomeia e reordena os exercícios)...
        $r = $this->rascunho();
        $r['days'][0]['exercises'] = array_reverse($r['days'][0]['exercises']);
        $r['days'][0]['exercises'][1]['name'] = 'Supino reto';
        $this->salvar($r)->assertOk();

        // ...e o progresso do supino continua lá.
        $supino = collect($this->getJson('/api/progress')->json('exercises'))->firstWhere('name', 'Supino reto');
        $this->assertCount(1, $supino['points']);
    }

    public function test_adiciona_e_remove_exercicios_e_dias(): void
    {
        $r = $this->rascunho();
        $r['days'][0]['exercises'][] = ['name' => 'Tríceps na polia', 'sets' => 3, 'reps' => '10-12', 'rest' => '60s'];
        unset($r['days'][0]['exercises'][1]); // tira o crucifixo
        $r['days'][0]['exercises'] = array_values($r['days'][0]['exercises']);
        array_pop($r['days']); // tira o dia B
        $r['days'][] = ['weekday' => 5, 'name' => 'Dia C', 'focus' => 'Pernas', 'exercises' => [
            ['name' => 'Agachamento', 'sets' => 4, 'reps' => '6-8', 'rest' => '120s'],
        ]];

        $resp = $this->salvar($r)->assertOk();

        $this->assertSame(['Supino', 'Tríceps na polia'], array_column($resp->json('data.days.0.exercises'), 'name'));
        $this->assertSame([1, 5], array_column($resp->json('data.days'), 'weekday'));
        $this->assertDatabaseMissing('plan_exercises', ['name' => 'Crucifixo']);
        $this->assertDatabaseMissing('plan_days', ['name' => 'Dia B']);
    }

    public function test_troca_dois_dias_de_lugar_sem_bater_no_indice_unico(): void
    {
        $r = $this->rascunho();
        [$r['days'][0]['weekday'], $r['days'][1]['weekday']] = [3, 1]; // segunda ↔ quarta

        $this->salvar($r)->assertOk()
            ->assertJsonPath('data.days.0.weekday', 3)
            ->assertJsonPath('data.days.1.weekday', 1);
    }

    public function test_edicao_feita_em_cima_de_versao_antiga_e_recusada_com_409(): void
    {
        // Aba 1 e aba 2 abrem o plano na versão 1. A aba 1 salva primeiro.
        $aba1 = $this->rascunho();
        $aba2 = $this->rascunho();
        $aba1['title'] = 'Salvo pela aba 1';
        $this->salvar($aba1)->assertOk();

        // A aba 2 tenta salvar a partir da versão 1: recusada, com o plano atual.
        $aba2['title'] = 'Salvo pela aba 2';
        $this->salvar($aba2)->assertStatus(409)
            ->assertJsonPath('current_plan.title', 'Salvo pela aba 1')
            ->assertJsonPath('current_plan.version', 2);

        $this->assertDatabaseHas('workout_plans', ['id' => $this->plano['id'], 'title' => 'Salvo pela aba 1']);
    }

    public function test_recusa_id_de_exercicio_de_outro_plano(): void
    {
        $alheio = $this->postJson('/api/plans', [
            'goal' => 'forca', 'level' => 'iniciante', 'equipment' => 'halteres', 'title' => 'Outro',
            'days' => [['weekday' => 2, 'name' => 'X', 'focus' => 'x', 'exercises' => [
                ['name' => 'Rosca', 'sets' => 3, 'reps' => '10', 'rest' => '45s'],
            ]]],
        ])->json('data.days.0.exercises.0.id');

        $r = $this->rascunho();
        $r['days'][0]['exercises'][0]['id'] = $alheio;

        $this->salvar($r)->assertStatus(422)->assertJsonValidationErrors('days.0.exercises.0.id');
        $this->assertDatabaseHas('plan_exercises', ['id' => $alheio, 'name' => 'Rosca']); // intacto
    }

    public function test_valida_o_plano_editado(): void
    {
        $r = $this->rascunho();
        $r['days'][0]['exercises'] = [];
        $r['days'][1]['weekday'] = 1;

        $this->salvar($r)->assertStatus(422)
            ->assertJsonValidationErrors(['days.0.exercises', 'days.1.weekday']);
    }

    public function test_outro_usuario_nao_edita(): void
    {
        $this->actingAs(User::factory()->create());

        $this->salvar($this->rascunho())->assertNotFound();
    }
}
