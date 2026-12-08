<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonalTest extends TestCase
{
    use RefreshDatabase;

    private User $personal;

    private User $aluno;

    private array $planoDoAluno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->personal = User::factory()->personalAprovado()->create(['name' => 'Carlos']);
        $this->aluno = User::factory()->create(['name' => 'Ana']);

        // Ana monta o próprio plano e entra com o código do Carlos.
        $this->actingAs($this->aluno);
        $this->planoDoAluno = $this->postJson('/api/plans', $this->payload('Plano da Ana'))->json('data');
        $this->postJson('/api/me/personal', ['codigo' => $this->personal->invite_code])->assertOk();
    }

    private function payload(string $titulo): array
    {
        return [
            'goal' => 'hipertrofia', 'level' => 'iniciante', 'equipment' => 'academia_completa', 'titulo' => $titulo,
            'dias' => [['dia_semana' => 1, 'nome' => 'Dia A', 'foco' => 'Peito', 'exercicios' => [
                ['nome' => 'Supino', 'series' => 3, 'repeticoes' => '8-12', 'descanso' => '60s'],
            ]]],
        ];
    }

    private function edicao(array $plano, string $titulo): array
    {
        return [
            'versao' => $plano['versao'], 'titulo' => $titulo,
            'dias' => array_map(fn ($d) => [
                'id' => $d['id'], 'dia_semana' => $d['dia_semana'], 'nome' => $d['nome'], 'foco' => $d['foco'],
                'exercicios' => array_map(fn ($e) => array_intersect_key($e, array_flip(['id', 'nome', 'series', 'repeticoes', 'descanso'])), $d['exercicios']),
            ], $plano['dias']),
        ];
    }

    // ---------- cadastro e convite ----------

    public function test_codigo_de_convite_tem_6_caracteres_sem_ambiguos(): void
    {
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', $this->personal->invite_code);
    }

    public function test_aluno_entra_com_o_codigo_mesmo_digitado_de_outro_jeito(): void
    {
        $outro = User::factory()->create();
        $this->actingAs($outro);
        $codigo = strtolower(substr($this->personal->invite_code, 0, 3).'-'.substr($this->personal->invite_code, 3));

        $this->postJson('/api/me/personal', ['codigo' => $codigo])
            ->assertOk()
            ->assertJsonPath('personal.nome', 'Carlos');
    }

    public function test_codigo_errado_e_personal_se_vinculando_sao_recusados(): void
    {
        $this->postJson('/api/me/personal', ['codigo' => 'ZZZZZZ'])->assertStatus(422);

        $this->actingAs(User::factory()->personalAprovado()->create());
        $this->postJson('/api/me/personal', ['codigo' => $this->personal->invite_code])->assertStatus(422);
    }

    public function test_codigo_novo_invalida_o_antigo_mas_mantem_quem_ja_entrou(): void
    {
        $antigo = $this->personal->invite_code;
        $this->actingAs($this->personal);
        $novo = $this->postJson('/api/me/invite-code')->assertOk()->json('codigo_convite');
        $this->assertNotSame($antigo, $novo);

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/me/personal', ['codigo' => $antigo])->assertStatus(422);

        $this->assertSame($this->personal->id, $this->aluno->fresh()->personal_id); // Ana continua
    }

    // ---------- o que o personal pode ----------

    public function test_personal_ve_a_lista_de_alunos_dele(): void
    {
        User::factory()->create(['name' => 'Aluno de outro personal']);
        $this->actingAs($this->personal);

        $this->getJson('/api/alunos')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nome', 'Ana')
            ->assertJsonPath('data.0.plano_ativo.titulo', 'Plano da Ana');
    }

    public function test_personal_ve_e_edita_o_plano_do_aluno_com_autoria(): void
    {
        $this->actingAs($this->personal);

        $this->getJson("/api/plans/{$this->planoDoAluno['id']}")->assertOk()
            ->assertJsonPath('data.e_meu', false)
            ->assertJsonPath('data.dono.nome', 'Ana');

        $this->putJson("/api/plans/{$this->planoDoAluno['id']}", $this->edicao($this->planoDoAluno, 'Ajustado pelo Carlos'))
            ->assertOk()
            ->assertJsonPath('data.montado_por.nome', 'Ana')        // quem montou não muda
            ->assertJsonPath('data.editado_por.nome', 'Carlos')     // quem editou por último
            ->assertJsonPath('data.editado_por.papel', 'personal');
    }

    public function test_personal_monta_um_plano_para_o_aluno(): void
    {
        $this->actingAs($this->personal);

        $this->postJson("/api/alunos/{$this->aluno->id}/plans", $this->payload('Plano do Carlos para a Ana'))
            ->assertCreated()
            ->assertJsonPath('data.dono.nome', 'Ana')
            ->assertJsonPath('data.montado_por.nome', 'Carlos')
            ->assertJsonPath('data.ativo', false); // a Ana já tem um plano em uso

        $this->actingAs($this->aluno);
        $this->getJson('/api/plans')->assertJsonCount(2, 'data'); // aparece para a Ana
    }

    public function test_personal_ve_o_historico_e_o_progresso_do_aluno(): void
    {
        $s = $this->postJson("/api/plan-days/{$this->planoDoAluno['dias'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $this->putJson("/api/sessions/{$s['id']}/exercises/{$s['exercicios'][0]['id']}/sets/1", ['carga_kg' => 30, 'reps' => 10]);

        $this->actingAs($this->personal);

        $this->getJson("/api/sessions/{$s['id']}")->assertOk();
        $this->getJson("/api/alunos/{$this->aluno->id}")->assertOk()->assertJsonPath('treinos.0.dia_nome', 'Dia A');
        $this->getJson("/api/alunos/{$this->aluno->id}/progress")->assertOk()->assertJsonCount(1, 'exercicios.0.pontos');
    }

    // ---------- o que o personal NÃO pode ----------

    public function test_personal_nao_exclui_plano_nem_treina_pelo_aluno(): void
    {
        $s = $this->postJson("/api/plan-days/{$this->planoDoAluno['dias'][0]['id']}/sessions", ['date' => '2026-12-07'])->json('data');
        $this->actingAs($this->personal);

        $this->deleteJson("/api/plans/{$this->planoDoAluno['id']}")->assertNotFound();
        $this->postJson("/api/plan-days/{$this->planoDoAluno['dias'][0]['id']}/sessions", ['date' => '2026-12-08'])->assertNotFound();
        $this->putJson("/api/sessions/{$s['id']}/exercises/{$s['exercicios'][0]['id']}/sets/1", ['carga_kg' => 99, 'reps' => 1])->assertNotFound();
        $this->patchJson("/api/sessions/{$s['id']}/exercises/{$s['exercicios'][0]['id']}", ['feito' => true])->assertNotFound();

        $this->assertDatabaseCount('session_sets', 0);
    }

    public function test_outro_personal_nao_ve_nada_do_aluno(): void
    {
        $this->actingAs(User::factory()->personalAprovado()->create());

        $this->getJson('/api/alunos')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/alunos/{$this->aluno->id}")->assertNotFound();
        $this->getJson("/api/alunos/{$this->aluno->id}/progress")->assertNotFound();
        $this->getJson("/api/plans/{$this->planoDoAluno['id']}")->assertNotFound();
        $this->postJson("/api/alunos/{$this->aluno->id}/plans", $this->payload('x'))->assertNotFound();
    }

    public function test_aluno_que_se_desvincula_some_para_o_personal_na_hora(): void
    {
        $this->deleteJson('/api/me/personal')->assertOk()->assertJsonPath('personal', null);

        $this->actingAs($this->personal);
        $this->getJson('/api/alunos')->assertJsonCount(0, 'data');
        $this->getJson("/api/plans/{$this->planoDoAluno['id']}")->assertNotFound();
        $this->putJson("/api/plans/{$this->planoDoAluno['id']}", $this->edicao($this->planoDoAluno, 'x'))->assertNotFound();
    }

    public function test_aluno_nao_acessa_telas_de_personal(): void
    {
        $outroAluno = User::factory()->create(['personal_id' => $this->personal->id]);

        $this->getJson('/api/alunos')->assertNotFound();
        $this->getJson("/api/alunos/{$outroAluno->id}")->assertNotFound();
    }
}
