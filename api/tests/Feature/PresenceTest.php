<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresenceTest extends TestCase
{
    use RefreshDatabase;

    private User $personal;

    private User $aluno;

    private int $plano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->personal = User::factory()->personalAprovado()->create(['name' => 'Carlos']);
        $this->aluno = User::factory()->create(['name' => 'Ana', 'personal_id' => $this->personal->id]);

        $this->actingAs($this->aluno);
        $this->plano = $this->postJson('/api/plans', [
            'goal' => 'strength', 'level' => 'beginner', 'equipment' => 'dumbbells', 'title' => 'P',
            'days' => [['weekday' => 1, 'name' => 'A', 'focus' => 'x', 'exercises' => [
                ['name' => 'Rosca', 'sets' => 3, 'reps' => '10', 'rest' => '45s'],
            ]]],
        ])->json('data.id');
    }

    public function test_quem_esta_editando_aparece_para_os_outros_mas_nao_para_si(): void
    {
        $this->actingAs($this->personal);
        $this->postJson("/api/plans/{$this->plano}/editing")->assertOk()->assertJsonCount(0, 'data.editing_now');
        $this->getJson("/api/plans/{$this->plano}")->assertJsonCount(0, 'data.editing_now'); // não mostra a si mesmo

        $this->actingAs($this->aluno);
        $this->getJson("/api/plans/{$this->plano}")
            ->assertJsonPath('data.editing_now.0.name', 'Carlos')
            ->assertJsonPath('data.editing_now.0.role', 'trainer');

        // A Ana abre o editor também: o heartbeat dela já mostra o Carlos.
        $this->postJson("/api/plans/{$this->plano}/editing")->assertJsonPath('data.editing_now.0.name', 'Carlos');
    }

    public function test_aviso_expira_sozinho_se_o_editor_para_de_avisar(): void
    {
        $this->actingAs($this->personal);
        $this->postJson("/api/plans/{$this->plano}/editing");

        $this->travel(61)->seconds(); // fechou a aba sem avisar

        $this->actingAs($this->aluno);
        $this->getJson("/api/plans/{$this->plano}")->assertJsonCount(0, 'data.editing_now');
    }

    public function test_sair_do_editor_tira_o_aviso_na_hora(): void
    {
        $this->actingAs($this->personal);
        $this->postJson("/api/plans/{$this->plano}/editing");
        $this->deleteJson("/api/plans/{$this->plano}/editing")->assertNoContent();

        $this->actingAs($this->aluno);
        $this->getJson("/api/plans/{$this->plano}")->assertJsonCount(0, 'data.editing_now');
    }

    public function test_heartbeat_informa_a_versao_atual(): void
    {
        $this->postJson("/api/plans/{$this->plano}/editing")->assertJsonPath('data.version', 1);
    }

    public function test_quem_nao_pode_editar_nao_aparece_como_editando(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson("/api/plans/{$this->plano}/editing")->assertNotFound();
        $this->assertDatabaseCount('plan_presences', 0);
    }
}
