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
            'titulo' => 'Plano original',
            'dias' => [
                ['dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito', 'exercicios' => [
                    ['nome' => 'Supino', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
                    ['nome' => 'Crucifixo', 'series' => 3, 'repeticoes' => '12', 'descanso' => '60s'],
                ]],
                ['dia_semana' => 3, 'nome' => 'Dia B', 'foco' => 'Costas', 'exercicios' => [
                    ['nome' => 'Remada', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '90s'],
                ]],
            ],
        ])->json('data');
    }

    /** O plano como o editor manda: o que veio da API, com a versão. */
    private function rascunho(): array
    {
        return [
            'versao' => $this->plano['versao'],
            'titulo' => $this->plano['titulo'],
            'dias' => array_map(fn ($d) => [
                'id' => $d['id'], 'dia_semana' => $d['dia_semana'], 'nome' => $d['nome'], 'foco' => $d['foco'],
                'exercicios' => array_map(fn ($e) => array_intersect_key($e, array_flip(['id', 'nome', 'series', 'repeticoes', 'descanso'])), $d['exercicios']),
            ], $this->plano['dias']),
        ];
    }

    private function salvar(array $rascunho)
    {
        return $this->putJson("/api/plans/{$this->plano['id']}", $rascunho);
    }

    public function test_edita_no_lugar_mantendo_os_ids(): void
    {
        $r = $this->rascunho();
        $supinoId = $r['dias'][0]['exercicios'][0]['id'];
        $r['titulo'] = 'Plano editado';
        $r['dias'][0]['exercicios'][0]['nome'] = 'Supino reto com barra'; // correção de nome
        $r['dias'][0]['exercicios'][0]['series'] = 5;

        $this->salvar($r)->assertOk()
            ->assertJsonPath('data.titulo', 'Plano editado')
            ->assertJsonPath('data.versao', 2)
            ->assertJsonPath('data.dias.0.exercicios.0.id', $supinoId) // mesmo id
            ->assertJsonPath('data.dias.0.exercicios.0.nome', 'Supino reto com barra')
            ->assertJsonPath('data.dias.0.exercicios.0.series', 5);
    }

    public function test_editar_o_plano_preserva_o_historico_de_treinos(): void
    {
        // Treina o supino uma vez...
        $s = $this->postJson("/api/plan-days/{$this->plano['dias'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $this->putJson("/api/sessions/{$s['id']}/exercises/{$s['exercicios'][0]['id']}/sets/1", ['carga_kg' => 30, 'reps' => 10]);

        // ...edita o plano (renomeia e reordena os exercícios)...
        $r = $this->rascunho();
        $r['dias'][0]['exercicios'] = array_reverse($r['dias'][0]['exercicios']);
        $r['dias'][0]['exercicios'][1]['nome'] = 'Supino reto';
        $this->salvar($r)->assertOk();

        // ...e o progresso do supino continua lá.
        $supino = collect($this->getJson('/api/progress')->json('exercicios'))->firstWhere('nome', 'Supino reto');
        $this->assertCount(1, $supino['pontos']);
    }

    public function test_adiciona_e_remove_exercicios_e_dias(): void
    {
        $r = $this->rascunho();
        $r['dias'][0]['exercicios'][] = ['nome' => 'Tríceps na polia', 'series' => 3, 'repeticoes' => '10-12', 'descanso' => '60s'];
        unset($r['dias'][0]['exercicios'][1]); // tira o crucifixo
        $r['dias'][0]['exercicios'] = array_values($r['dias'][0]['exercicios']);
        array_pop($r['dias']); // tira o dia B
        $r['dias'][] = ['dia_semana' => 5, 'nome' => 'Dia C', 'foco' => 'Pernas', 'exercicios' => [
            ['nome' => 'Agachamento', 'series' => 4, 'repeticoes' => '6-8', 'descanso' => '120s'],
        ]];

        $resp = $this->salvar($r)->assertOk();

        $this->assertSame(['Supino', 'Tríceps na polia'], array_column($resp->json('data.dias.0.exercicios'), 'nome'));
        $this->assertSame([1, 5], array_column($resp->json('data.dias'), 'dia_semana'));
        $this->assertDatabaseMissing('plan_exercises', ['name' => 'Crucifixo']);
        $this->assertDatabaseMissing('plan_days', ['name' => 'Dia B']);
    }

    public function test_troca_dois_dias_de_lugar_sem_bater_no_indice_unico(): void
    {
        $r = $this->rascunho();
        [$r['dias'][0]['dia_semana'], $r['dias'][1]['dia_semana']] = [3, 1]; // segunda ↔ quarta

        $this->salvar($r)->assertOk()
            ->assertJsonPath('data.dias.0.dia_semana', 3)
            ->assertJsonPath('data.dias.1.dia_semana', 1);
    }

    public function test_edicao_feita_em_cima_de_versao_antiga_e_recusada_com_409(): void
    {
        // Aba 1 e aba 2 abrem o plano na versão 1. A aba 1 salva primeiro.
        $aba1 = $this->rascunho();
        $aba2 = $this->rascunho();
        $aba1['titulo'] = 'Salvo pela aba 1';
        $this->salvar($aba1)->assertOk();

        // A aba 2 tenta salvar a partir da versão 1: recusada, com o plano atual.
        $aba2['titulo'] = 'Salvo pela aba 2';
        $this->salvar($aba2)->assertStatus(409)
            ->assertJsonPath('plano_atual.titulo', 'Salvo pela aba 1')
            ->assertJsonPath('plano_atual.versao', 2);

        $this->assertDatabaseHas('workout_plans', ['id' => $this->plano['id'], 'title' => 'Salvo pela aba 1']);
    }

    public function test_recusa_id_de_exercicio_de_outro_plano(): void
    {
        $alheio = $this->postJson('/api/plans', [
            'goal' => 'forca', 'level' => 'iniciante', 'equipment' => 'halteres', 'titulo' => 'Outro',
            'dias' => [['dia_semana' => 2, 'nome' => 'X', 'foco' => 'x', 'exercicios' => [
                ['nome' => 'Rosca', 'series' => 3, 'repeticoes' => '10', 'descanso' => '45s'],
            ]]],
        ])->json('data.dias.0.exercicios.0.id');

        $r = $this->rascunho();
        $r['dias'][0]['exercicios'][0]['id'] = $alheio;

        $this->salvar($r)->assertStatus(422)->assertJsonValidationErrors('dias.0.exercicios.0.id');
        $this->assertDatabaseHas('plan_exercises', ['id' => $alheio, 'name' => 'Rosca']); // intacto
    }

    public function test_valida_o_plano_editado(): void
    {
        $r = $this->rascunho();
        $r['dias'][0]['exercicios'] = [];
        $r['dias'][1]['dia_semana'] = 1;

        $this->salvar($r)->assertStatus(422)
            ->assertJsonValidationErrors(['dias.0.exercicios', 'dias.1.dia_semana']);
    }

    public function test_outro_usuario_nao_edita(): void
    {
        $this->actingAs(User::factory()->create());

        $this->salvar($this->rascunho())->assertNotFound();
    }
}
