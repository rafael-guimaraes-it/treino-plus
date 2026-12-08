<?php

namespace App\Enums;

enum Equipment: string
{
    use HasOptions;

    case FullGym = 'full_gym';
    case Dumbbells = 'dumbbells';
    case Bodyweight = 'bodyweight';

    public function label(): string
    {
        return match ($this) {
            self::FullGym => 'Academia completa',
            self::Dumbbells => 'Só halteres em casa',
            self::Bodyweight => 'Casa, sem equipamento',
        };
    }
}
