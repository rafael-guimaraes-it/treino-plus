<?php

namespace Tests\Unit;

use App\Services\ProgressionRule;
use PHPUnit\Framework\TestCase;

/** A regra é uma função pura: teste de unidade, sem banco e sem Laravel. */
class ProgressionRuleTest extends TestCase
{
    private function treino(string $data, array $series): array
    {
        return ['data' => $data, 'series' => array_map(
            fn ($s, $i) => ['serie' => $i + 1, 'carga_kg' => $s[0], 'reps' => $s[1]],
            $series, array_keys($series),
        )];
    }

    public function test_completou_o_topo_da_faixa_sobe_para_recomecar_no_inicio(): void
    {
        $r = (new ProgressionRule)->suggest(
            [$this->treino('2026-12-07', [[30, 12], [30, 12], [30, 12]])], '8-12', 3,
        );

        $this->assertSame(33.0, $r['carga_kg']); // ~10%: 12 reps com X ≈ 8 reps com 1,1·X
        $this->assertSame('8', $r['reps']);
    }

    public function test_faixa_estreita_sobe_menos(): void
    {
        $r = (new ProgressionRule)->suggest(
            [$this->treino('2026-12-07', [[100, 8], [100, 8], [100, 8]])], '6-8', 3,
        );

        $this->assertSame(105.5, $r['carga_kg']); // ~5,5%, não 10%
    }

    public function test_aumento_nunca_passa_de_10_por_cento(): void
    {
        $r = (new ProgressionRule)->suggest(
            [$this->treino('2026-12-07', [[100, 15], [100, 15]])], '6-15', 2,
        );

        $this->assertSame(110.0, $r['carga_kg']);
    }

    public function test_uma_serie_abaixo_do_topo_mantem_a_carga(): void
    {
        $r = (new ProgressionRule)->suggest(
            [$this->treino('2026-12-07', [[30, 12], [30, 12], [30, 10]])], '8-12', 3,
        );

        $this->assertSame(30.0, $r['carga_kg']);
        $this->assertSame('8-12', $r['reps']);
    }

    public function test_series_a_menos_que_o_planejado_nao_sobe(): void
    {
        $r = (new ProgressionRule)->suggest(
            [$this->treino('2026-12-07', [[30, 12], [30, 12]])], '8-12', 3,
        );

        $this->assertSame(30.0, $r['carga_kg']);
    }

    public function test_dois_treinos_abaixo_da_faixa_reduz_a_carga(): void
    {
        $r = (new ProgressionRule)->suggest([
            $this->treino('2026-12-14', [[40, 7], [40, 6], [40, 5]]),
            $this->treino('2026-12-07', [[40, 8], [40, 6], [40, 6]]),
        ], '8-12', 3);

        $this->assertSame(36.0, $r['carga_kg']);
    }

    public function test_so_um_treino_abaixo_da_faixa_ainda_mantem(): void
    {
        $r = (new ProgressionRule)->suggest([
            $this->treino('2026-12-14', [[40, 7], [40, 6], [40, 5]]),
            $this->treino('2026-12-07', [[37.5, 10], [37.5, 9], [37.5, 8]]),
        ], '8-12', 3);

        $this->assertSame(40.0, $r['carga_kg']);
    }

    public function test_sem_historico_ou_so_peso_do_corpo_nao_sugere(): void
    {
        $regra = new ProgressionRule;

        $this->assertNull($regra->suggest([], '8-12', 3));
        $this->assertNull($regra->suggest([$this->treino('2026-12-07', [[null, 15]])], '15', 3));
    }

    public function test_entende_formatos_de_reps(): void
    {
        $this->assertSame([8, 12], ProgressionRule::faixa('8-12'));
        $this->assertSame([8, 12], ProgressionRule::faixa('8 a 12'));
        $this->assertSame([10, 10], ProgressionRule::faixa('10'));
        $this->assertNull(ProgressionRule::faixa('até a falha'));
    }
}
