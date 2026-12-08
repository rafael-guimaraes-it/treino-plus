<?php

namespace App\Enums;

/** De onde veio a sugestão de carga: da IA, ou da regra de progressão (IA indisponível ou fora dos limites). */
enum SuggestionSource: string
{
    case Ai = 'ai';
    case Rule = 'rule';
}
