<?php

namespace App\Exceptions\Ai;

/**
 * Problema do nosso lado: chave ausente ou inválida, modelo que não existe (400/401/403/404).
 * Não passa sozinho, então vai para o log como erro: alguém precisa mexer no .env.
 */
class AiMisconfigured extends AiException
{
    public function userMessage(): string
    {
        return 'A IA não está disponível neste servidor no momento.';
    }

    public function status(): int
    {
        return 503;
    }

    protected function logLevel(): string
    {
        return 'error';
    }
}
