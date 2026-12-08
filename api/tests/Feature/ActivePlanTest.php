<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\LogaUsuario;
use Tests\TestCase;

class ActivePlanTest extends TestCase
{
    use LogaUsuario, RefreshDatabase;

    private function salvarPlano(string $titulo): int
    {
        return $this->postJson('/api/plans', [
            'goal' => 'hipertrofia',
            'level' => 'iniciante',
            'equipment' => 'academia_completa',
            'title' => $titulo,
            'days' => [[
                'weekday' => 1,
                'name' => 'Dia A',
                'focus' => 'Peito',
                'exercises' => [['name' => 'Supino', 'sets' => 4, 'reps' => '8-12', 'rest' => '60s']],
            ]],
        ])->assertCreated()->json('data.id');
    }

    public function test_primeiro_plano_salvo_ja_vira_o_ativo(): void
    {
        $id = $this->salvarPlano('Primeiro');

        $this->getJson("/api/plans/{$id}")->assertJsonPath('data.is_active', true);
    }

    public function test_salvar_outro_plano_nao_troca_o_ativo(): void
    {
        $primeiro = $this->salvarPlano('Primeiro');
        $segundo = $this->salvarPlano('Segundo');

        $this->getJson("/api/plans/{$primeiro}")->assertJsonPath('data.is_active', true);
        $this->getJson("/api/plans/{$segundo}")->assertJsonPath('data.is_active', false);
    }

    public function test_ativar_um_plano_desativa_o_anterior(): void
    {
        $primeiro = $this->salvarPlano('Primeiro');
        $segundo = $this->salvarPlano('Segundo');

        $this->postJson("/api/plans/{$segundo}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->getJson("/api/plans/{$primeiro}")->assertJsonPath('data.is_active', false);
        $this->assertSame(1, WorkoutPlan::where('is_active', true)->count());
    }

    public function test_ativar_o_que_ja_esta_ativo_nao_quebra(): void
    {
        $id = $this->salvarPlano('Primeiro');

        $this->postJson("/api/plans/{$id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_excluir_o_plano_ativo_deixa_nenhum_ativo(): void
    {
        $id = $this->salvarPlano('Primeiro');
        $this->salvarPlano('Segundo');

        $this->deleteJson("/api/plans/{$id}")->assertNoContent();

        $this->assertSame(0, WorkoutPlan::where('is_active', true)->count());
    }

    public function test_o_banco_recusa_dois_planos_ativos(): void
    {
        $this->salvarPlano('Primeiro'); // ativo

        // Passando por fora do activate(), direto no banco: o índice parcial barra.
        $this->expectException(UniqueConstraintViolationException::class);

        $this->usuario->plans()->create([
            'title' => 'Intruso',
            'goal' => 'forca',
            'level' => 'iniciante',
            'equipment' => 'halteres',
            'is_active' => true,
        ]);
    }

    public function test_cada_usuario_tem_o_proprio_plano_ativo(): void
    {
        $this->salvarPlano('Meu');

        // Outra pessoa salva o primeiro plano dela: também vira ativo, sem mexer no meu.
        $outra = User::factory()->create();
        $this->actingAs($outra);
        $this->salvarPlano('Dela');

        $this->assertSame(2, WorkoutPlan::where('is_active', true)->count());
        $this->assertTrue($this->usuario->plans()->first()->is_active);
    }
}
