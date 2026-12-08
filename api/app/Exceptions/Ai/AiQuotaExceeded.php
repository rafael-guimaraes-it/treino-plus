<?php

namespace App\Exceptions\Ai;

/** 429 do Gemini: cota estourada. Repetir não adianta (por isso não há retry). */
class AiQuotaExceeded extends AiException
{
    public function userMessage(): string
    {
        return 'A IA atingiu o limite de uso por agora. Tente de novo mais tarde.';
    }

    public function status(): int
    {
        return 503;
    }
}
