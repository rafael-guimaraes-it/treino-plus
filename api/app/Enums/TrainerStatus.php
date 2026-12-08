<?php

namespace App\Enums;

/** Cadastro de personal: nasce pendente e só ganha código de convite depois de aprovado. */
enum TrainerStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
