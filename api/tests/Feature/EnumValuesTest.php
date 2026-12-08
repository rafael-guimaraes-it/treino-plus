<?php

namespace Tests\Feature;

use App\Enums\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Valores guardados vêm dos enums (app/Enums); a lista do formulário sai da API. */
class EnumValuesTest extends TestCase
{
    use RefreshDatabase;

    public function test_opcoes_do_formulario_vem_dos_enums(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/options')
            ->assertOk()
            ->assertJsonCount(count(Goal::cases()), 'data.goals')
            ->assertJsonPath('data.goals.0', ['value' => 'hypertrophy', 'label' => 'Hipertrofia (ganhar massa)'])
            ->assertJsonPath('data.levels.0.value', 'beginner')
            ->assertJsonPath('data.equipment.0.value', 'full_gym');
    }

    public function test_valor_antigo_em_portugues_e_recusado(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/plan/generate', [
            'goal' => 'hipertrofia', 'level' => 'beginner', 'equipment' => 'full_gym', 'weekdays' => [1],
        ])->assertStatus(422)->assertJsonValidationErrors('goal');
    }
}
