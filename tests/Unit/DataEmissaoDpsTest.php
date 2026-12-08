<?php

namespace Tests\Unit;

use App\Services\DataEmissaoDps;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class DataEmissaoDpsTest extends TestCase
{
    public function test_recua_a_emissao_para_absorver_relogio_adiantado_do_servidor(): void
    {
        $servidor = new DateTimeImmutable('2026-12-08T11:36:33-03:00');

        $this->assertSame('2026-12-08T11:33:33-03:00', DataEmissaoDps::aPartirDe($servidor)->format('c'));
    }

    public function test_converte_para_o_fuso_de_brasilia(): void
    {
        $utc = new DateTimeImmutable('2026-12-08T14:36:33', new DateTimeZone('UTC'));

        $this->assertSame('2026-12-08T11:33:33-03:00', DataEmissaoDps::aPartirDe($utc)->format('c'));
    }

    public function test_competencia_acompanha_a_data_da_emissao_na_virada_do_dia(): void
    {
        $emissao = DataEmissaoDps::aPartirDe(new DateTimeImmutable('2026-12-09T00:01:00-03:00'));

        $this->assertSame('2026-12-08T23:58:00-03:00', $emissao->format('c'));
        $this->assertSame('2026-12-08', $emissao->format('Y-m-d'));
    }

    public function test_emissao_atual_nunca_fica_a_frente_do_relogio_local(): void
    {
        $this->assertLessThan(new DateTimeImmutable('now'), DataEmissaoDps::agora());
    }
}
