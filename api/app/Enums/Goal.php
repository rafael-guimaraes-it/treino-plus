<?php

namespace App\Enums;

enum Goal: string
{
    use HasOptions;

    case Hypertrophy = 'hypertrophy';
    case Strength = 'strength';
    case FatLoss = 'fat_loss';
    case Conditioning = 'conditioning';

    public function label(): string
    {
        return match ($this) {
            self::Hypertrophy => 'Hipertrofia (ganhar massa)',
            self::Strength => 'Força',
            self::FatLoss => 'Emagrecimento',
            self::Conditioning => 'Condicionamento',
        };
    }
}
