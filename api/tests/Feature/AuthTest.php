<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_cria_o_usuario_ja_logado(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Rafael',
            'email' => 'rafael@exemplo.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertCreated()->assertJson(['data' => ['name' => 'Rafael', 'email' => 'rafael@exemplo.com']]);

        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('senha-segura', User::first()->password)); // gravada com hash
        $this->assertNotSame('senha-segura', User::first()->password);
    }

    public function test_cadastro_valida_os_dados(): void
    {
        User::factory()->create(['email' => 'ja@existe.com']);

        $this->postJson('/api/register', [
            'name' => '', 'email' => 'ja@existe.com', 'password' => 'curta', 'password_confirmation' => 'outra',
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_e_me_e_logout(): void
    {
        User::factory()->create(['email' => 'a@b.com', 'password' => 'senha-segura']);

        $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => 'senha-segura'])->assertOk();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.email', 'a@b.com');

        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_senha_errada_e_email_inexistente_dao_a_mesma_mensagem(): void
    {
        User::factory()->create(['email' => 'a@b.com', 'password' => 'senha-segura']);

        $errada = $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => 'errada'])
            ->assertStatus(422)->json('errors.email.0');
        $inexistente = $this->postJson('/api/login', ['email' => 'ninguem@b.com', 'password' => 'errada'])
            ->assertStatus(422)->json('errors.email.0');

        $this->assertSame($errada, $inexistente); // não revela quais e-mails têm conta
        $this->assertGuest();
    }

    public function test_muitas_tentativas_de_login_sao_bloqueadas(): void
    {
        User::factory()->create(['email' => 'a@b.com', 'password' => 'senha-segura']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => "chute-{$i}"])->assertStatus(422);
        }

        // 6ª tentativa no mesmo minuto: bloqueada, mesmo com a senha certa.
        $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => 'senha-segura'])->assertStatus(429);
    }

    public function test_rotas_da_api_exigem_login(): void
    {
        foreach ([
            ['GET', '/api/me'], ['GET', '/api/plans'], ['POST', '/api/plans'], ['GET', '/api/plans/1'],
            ['POST', '/api/plan/generate'], ['POST', '/api/plan-days/1/sessions'], ['GET', '/api/sessions/1'],
            ['PUT', '/api/sessions/1/exercises/1/sets/1'], ['POST', '/api/sessions/1/suggestions'], ['GET', '/api/progress'],
        ] as [$metodo, $url]) {
            $this->json($metodo, $url)->assertUnauthorized();
        }
    }
}
