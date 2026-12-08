<?php

namespace App\Enums;

/** Assunto de uma observação da IA sobre a edição do plano. */
enum ReviewNoteType: string
{
    case Overload = 'overload';       // grupo muscular trabalhado demais
    case Redundancy = 'redundancy';   // exercício que repete o trabalho de outro
    case Recovery = 'recovery';       // mesmo grupo em dias seguidos
    case Balance = 'balance';         // grupos esquecidos ou desproporção
    case Volume = 'volume';           // séries demais ou de menos para o nível
    case Other = 'other';
}
