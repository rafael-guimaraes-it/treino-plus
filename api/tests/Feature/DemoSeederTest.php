<?php

namespace Tests\Feature;

use App\Models\SessionSet;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O seeder da demo usa a mesma regra de progressão do app para simular semanas de treino.
 * Sem este teste, uma mudança no formato dos dados da regra quebra a demo em silêncio
 * (aconteceu na padronização do contrato da API).
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_da_demo_cria_contas_e_historico(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertTrue(User::where('email', 'demo@treinoplus.dev')->exists());
        $this->assertTrue(User::where('email', 'personal@treinoplus.dev')->exists());
        $this->assertGreaterThan(50, SessionSet::count());
    }
}
