<?php

namespace App\Services;

/**
 * Regra de progressão de carga: "dupla progressão".
 *
 *   1. Fez todas as séries no TOPO da faixa de reps (ex.: 12 em "8-12")? Sobe a carga
 *      o suficiente para recomeçar no INÍCIO da faixa (ver novaCarga()).
 *   2. Ficou ABAIXO da faixa dois treinos seguidos com a mesma carga? Reduz ~10% (deload).
 *   3. Senão, mantém a carga e busca mais reps.
 *
 * Código puro, sem banco e sem IA: é a base que sempre funciona, e o limite que a
 * IA não pode ultrapassar. Por ser função pura, o teste é direto (tests/Unit).
 */
class ProgressionRule
{
    /**
     * @param  list<array{data: string, series: list<array{serie: int, carga_kg: ?float, reps: int}>}>  $treinos  mais recente primeiro
     * @return array{carga_kg: float, reps: string, motivo: string}|null  null = sem base para sugerir carga
     */
    public function suggest(array $treinos, string $repsPlanejadas, int $seriesPlanejadas): ?array
    {
        $ultimo = $treinos[0] ?? null;
        $faixa = self::faixa($repsPlanejadas);

        if (! $ultimo || ! $faixa) {
            return null;
        }

        $carga = self::cargaDeTrabalho($ultimo['series']);
        if ($carga === null) {
            return null; // só peso do corpo: não há carga para sugerir
        }

        [$min, $max] = $faixa;
        $repsNaCarga = self::repsNaCarga($ultimo['series'], $carga);
        $textoFaixa = $min === $max ? (string) $min : "{$min}-{$max}";

        $completouTudo = count($ultimo['series']) >= $seriesPlanejadas
            && count($repsNaCarga) >= $seriesPlanejadas
            && min($repsNaCarga) >= $max;

        if ($completouTudo) {
            $nova = self::novaCarga($carga, $min, $max);
            $percentual = (int) round(($nova / $carga - 1) * 100);

            return [
                'carga_kg' => $nova,
                'reps' => (string) $min,
                'motivo' => "Você fez {$max} reps em todas as séries com ".self::kg($carga).". Suba {$percentual}% para ".self::kg($nova)." e recomece em {$min}.",
            ];
        }

        $anterior = $treinos[1] ?? null;
        $abaixoAgora = min($repsNaCarga) < $min;
        $abaixoAntes = $anterior
            && self::cargaDeTrabalho($anterior['series']) === $carga
            && min(self::repsNaCarga($anterior['series'], $carga)) < $min;

        if ($abaixoAgora && $abaixoAntes) {
            $nova = self::arredondar($carga * 0.9);

            return [
                'carga_kg' => $nova,
                'reps' => $textoFaixa,
                'motivo' => 'Dois treinos abaixo de '.$min.' reps com '.self::kg($carga).'. Reduza para '.self::kg($nova).' e reconstrua.',
            ];
        }

        return [
            'carga_kg' => $carga,
            'reps' => $textoFaixa,
            'motivo' => 'Mantenha '.self::kg($carga)." e busque {$max} reps em todas as séries antes de subir.",
        ];
    }

    /** Limites que qualquer sugestão (inclusive da IA) precisa respeitar, a partir da última carga. */
    public static function limites(float $ultimaCarga): array
    {
        return [
            'min' => self::arredondar($ultimaCarga * 0.85),                     // deload de até 15%
            'max' => $ultimaCarga + max(2.5, self::arredondar($ultimaCarga * 0.10)), // salto de até 10% (mín. 2,5 kg)
        ];
    }

    /** "8-12" → [8, 12]; "10" → [10, 10]; "até a falha" → null */
    public static function faixa(string $reps): ?array
    {
        if (preg_match('/(\d+)\s*(?:-|–|a)\s*(\d+)/u', $reps, $m)) {
            return [min((int) $m[1], (int) $m[2]), max((int) $m[1], (int) $m[2])];
        }
        if (preg_match('/^\s*(\d+)\s*$/', $reps, $m)) {
            return [(int) $m[1], (int) $m[1]];
        }

        return null;
    }

    /** Carga de trabalho = a maior carga usada no treino. */
    public static function cargaDeTrabalho(array $series): ?float
    {
        $cargas = array_filter(array_column($series, 'carga_kg'), fn ($c) => $c !== null);

        return $cargas ? (float) max($cargas) : null;
    }

    private static function repsNaCarga(array $series, float $carga): array
    {
        return array_column(array_filter($series, fn ($s) => (float) $s['carga_kg'] === $carga), 'reps');
    }

    /**
     * Quanto subir depois de completar o topo da faixa: a carga com que se faria
     * o INÍCIO da faixa, pela fórmula de Epley (1RM = carga × (1 + reps/30)).
     *
     *   12 reps com X ⇒ 1RM ≈ 1,40·X. Com 1,10·X dá ≈ 8 reps.
     *   → faixa 8-12: sobe ~10%.   faixa 6-8: sobe ~5,5%.   (um % fixo não serve às duas)
     *
     * Teto de 10% (o mesmo limite imposto à IA) e um passo mínimo, para a carga
     * sempre andar quando a faixa é um número só ("10") ou a carga é pequena.
     */
    public static function novaCarga(float $carga, int $min, int $max): float
    {
        $alvo = $carga * (1 + $max / 30) / (1 + $min / 30);
        $nova = self::arredondar(min($alvo, $carga * 1.10));
        $passoMinimo = $carga < 20 ? 1.0 : 2.5; // halter leve: 2,5 kg já é muito

        return max($nova, $carga + $passoMinimo);
    }

    // Anilhas e halteres andam de 0,5 em 0,5 kg.
    public static function arredondar(float $kg): float
    {
        return round($kg * 2) / 2;
    }

    private static function kg(float $kg): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($kg, 2, '.', ''), '0'), '.')).' kg';
    }
}
