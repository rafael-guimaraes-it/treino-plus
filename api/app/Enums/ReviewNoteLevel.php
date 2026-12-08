<?php

namespace App\Enums;

enum ReviewNoteLevel: string
{
    case Warning = 'warning';
    case Tip = 'tip';
    case Ok = 'ok';
}
