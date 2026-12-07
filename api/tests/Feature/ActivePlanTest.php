<?php

namespace Tests\Feature;

use App\Models\WorkoutPlan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivePlanTest extends TestCase
{
    use RefreshDatabase;

    private function salvarPlano(string $titulo): int
    {
        return $this->postJson('/api/plans', [
            'goal' => 'hipertrofia',
            'level' => 'iniciante',
            'equipment' => 'academia_completa',
            'titulo' => $titulo,
            'dias' => [[
                'dia_semana' => 1,
                'nome' => 'Dia A',
                'foco' => 'Peito',
                'exercicios' => [['nome' => 'Supino', 'series' => 4, 'repeticoes' => '8-12', 'descanso' => '60s']],
            ]],
        ])->assertCreated()->json('data.id');
    }

    public function test_primeiro_plano_salvo_ja_vira_o_ativo(): void
    {
        $id = $this->salvarPlano('Primeiro');

        $this->getJson("/api/plans/{$id}")->assertJsonPath('data.ativo', true);
    }

    public function test_salvar_outro_plano_nao_troca_o_ativo(): void
    {
        $primeiro = $this->salvarPlano('Primeiro');
        $segundo = $this->salvarPlano('Segundo');

        $this->getJson("/api/plans/{$primeiro}")->assertJsonPath('data.ativo', true);
        $this->getJson("/api/plans/{$segundo}")->assertJsonPath('data.ativo', false);
    }

    public function test_ativar_um_plano_desativa_o_anterior(): void
    {
        $primeiro = $this->salvarPlano('Primeiro');
        $segundo = $this->salvarPlano('Segundo');

        $this->postJson("/api/plans/{$segundo}/activate")
            ->assertOk()
            ->assertJsonPath('data.ativo', true);

        $this->getJson("/api/plans/{$primeiro}")->assertJsonPath('data.ativo', false);
        $this->assertSame(1, WorkoutPlan::where('is_active', true)->count());
    }

    public function test_ativar_o_que_ja_esta_ativo_nao_quebra(): void
    {
        $id = $this->salvarPlano('Primeiro');

        $this->postJson("/api/plans/{$id}/activate")->assertOk()->assertJsonPath('data.ativo', true);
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

        WorkoutPlan::create([
            'title' => 'Intruso',
            'goal' => 'forca',
            'level' => 'iniciante',
            'equipment' => 'halteres',
            'is_active' => true,
        ]);
    }
}
