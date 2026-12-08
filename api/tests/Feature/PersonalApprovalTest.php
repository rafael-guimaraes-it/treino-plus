<?php

namespace Tests\Feature;

use App\Enums\TrainerStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ser personal não é autodeclarado: nasce pendente, alguém aprova, e o aluno confirma com quem vincula. */
class PersonalApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function cadastrarPersonal(array $extra = [])
    {
        return $this->postJson('/api/register', [
            'name' => 'Bia', 'email' => 'bia@x.com', 'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura', 'role' => 'trainer', ...$extra,
        ]);
    }

    public function test_cadastro_de_personal_nasce_pendente_sem_codigo(): void
    {
        $this->cadastrarPersonal()->assertCreated()
            ->assertJsonPath('data.role', 'trainer')
            ->assertJsonPath('data.trainer_status', 'pending')
            ->assertJsonPath('data.invite_code', null);
    }

    public function test_personal_pendente_nao_tem_alunos_nem_gera_codigo(): void
    {
        $this->actingAs(User::factory()->personalPendente()->create());

        $this->getJson('/api/students')->assertNotFound();
        $this->postJson('/api/me/invite-code')->assertNotFound();
    }

    public function test_aprovar_pelo_comando_gera_o_codigo(): void
    {
        $bia = User::factory()->personalPendente()->create(['email' => 'bia@x.com']);

        $this->artisan('treino:personal')->expectsOutputToContain('bia@x.com')->assertSuccessful();
        $this->artisan('treino:personal bia@x.com --aprovar')->assertSuccessful();

        $bia->refresh();
        $this->assertSame(TrainerStatus::Approved, $bia->personal_status);
        $this->assertNotNull($bia->invite_code);
    }

    public function test_aluno_confere_quem_e_o_personal_antes_de_vincular(): void
    {
        $carlos = User::factory()->personalAprovado()->create(['name' => 'Carlos']);
        $aluno = User::factory()->create();
        $this->actingAs($aluno);

        // Passo 1: confere. Ainda NÃO vinculou.
        $this->postJson('/api/me/trainer/preview', ['code' => $carlos->invite_code])
            ->assertOk()
            ->assertExactJson(['data' => ['name' => 'Carlos']]); // só o nome: nem e-mail nem outros dados
        $this->assertNull($aluno->fresh()->personal_id);

        // Passo 2: confirma.
        $this->postJson('/api/me/trainer', ['code' => $carlos->invite_code])->assertOk();
        $this->assertSame($carlos->id, $aluno->fresh()->personal_id);
    }

    public function test_recusar_um_personal_aprovado_corta_o_acesso_aos_alunos_na_hora(): void
    {
        $carlos = User::factory()->personalAprovado()->create(['email' => 'carlos@x.com']);
        $aluno = User::factory()->create(['personal_id' => $carlos->id]);
        $codigo = $carlos->invite_code;

        $this->actingAs($carlos);
        $this->getJson("/api/students/{$aluno->id}")->assertOk();

        $this->artisan('treino:personal carlos@x.com --recusar')->assertSuccessful();

        // Numa requisição de verdade, o usuário da sessão é lido do banco a cada pedido;
        // no teste, actingAs guarda o objeto em memória, então recarregamos.
        $this->actingAs($carlos->fresh());
        $this->getJson("/api/students/{$aluno->id}")->assertNotFound();
        $this->getJson('/api/students')->assertNotFound();

        // E o código antigo não vincula mais ninguém.
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/me/trainer/preview', ['code' => $codigo])->assertStatus(422);
    }

    public function test_personais_que_ja_existiam_passam_pela_aprovacao(): void
    {
        // A migration faz isso com os dados antigos; aqui, o equivalente com o model:
        $antigo = User::factory()->personalAprovado()->create();
        $antigo->forceFill(['personal_status' => TrainerStatus::Pending, 'invite_code' => null])->save();

        $this->actingAs($antigo);
        $this->getJson('/api/students')->assertNotFound();
    }
}
