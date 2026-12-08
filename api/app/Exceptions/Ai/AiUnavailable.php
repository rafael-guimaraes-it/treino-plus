<?php

namespace App\Exceptions\Ai;

/** Gemini fora do ar ou lento demais (5xx, timeout, sem conexão). Passa sozinho. */
class AiUnavailable extends AiException
{
    public function userMessage(): string
    {
        return 'A IA está indisponível agora. Tente de novo em alguns minutos.';
    }

    public function status(): int
    {
        return 503;
    }
}
