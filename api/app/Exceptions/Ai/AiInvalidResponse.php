<?php

namespace App\Exceptions\Ai;

/** A IA respondeu, mas não no formato pedido (sem texto, JSON inválido, estrutura errada). */
class AiInvalidResponse extends AiException
{
    public function userMessage(): string
    {
        return 'A IA devolveu uma resposta fora do formato. Tente de novo.';
    }

    public function status(): int
    {
        return 502; // Bad Gateway: o serviço de quem dependemos respondeu errado
    }
}
