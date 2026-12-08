<?php

namespace Tests\Concerns;

use App\Models\User;

/**
 * Testes que precisam de alguém logado: cria um usuário e "entra" com ele.
 * O Laravel chama setUpLogaUsuario() sozinho (setUp + nome do trait),
 * depois do RefreshDatabase, então as tabelas já existem.
 */
trait LogaUsuario
{
    protected User $usuario;

    protected function setUpLogaUsuario(): void
    {
        $this->usuario = User::factory()->create();
        $this->actingAs($this->usuario);
    }
}
