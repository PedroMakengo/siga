<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Shared\Enums\EstadoMarcacao;
use App\Shared\FeriadosAngola;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RegrasTest extends TestCase
{
    /** T-06 e T-07 do SDD 13. */
    public function testSemanaVaiDeSegundaADomingoEAtravessaOAno(): void
    {
        $semana = static fn (string $data): int => SemanaIso::chave(new DateTimeImmutable($data));

        self::assertSame(202651, $semana('2026-12-20'));
        self::assertSame(202652, $semana('2026-12-21'));
        self::assertSame(202653, $semana('2026-12-31'));
        self::assertSame(202653, $semana('2027-01-02'));
    }

    public function testSoCanceladaEExpiradaLibertamASemana(): void
    {
        $livres = array_filter(EstadoMarcacao::cases(), static fn (EstadoMarcacao $e): bool => !$e->contaParaLimiteSemanal());
        self::assertSame([EstadoMarcacao::Cancelada, EstadoMarcacao::Expirada], array_values($livres));
    }

    public function testPassagensDeEstado(): void
    {
        self::assertTrue(EstadoMarcacao::Reservada->podePassarA(EstadoMarcacao::Confirmada));
        self::assertTrue(EstadoMarcacao::Confirmada->podePassarA(EstadoMarcacao::Cancelada));
        self::assertTrue(EstadoMarcacao::EmFila->podePassarA(EstadoMarcacao::Cancelada));
        self::assertTrue(EstadoMarcacao::EmAtendimento->podePassarA(EstadoMarcacao::EmFila));
        self::assertFalse(EstadoMarcacao::EmFila->podePassarA(EstadoMarcacao::Concluida));
        self::assertFalse(EstadoMarcacao::Concluida->podePassarA(EstadoMarcacao::Cancelada));
        self::assertFalse(EstadoMarcacao::Cancelada->podePassarA(EstadoMarcacao::Confirmada));
    }

    public function testFeriadosMoveisDependemDaPascoa(): void
    {
        self::assertSame('2026-04-05', FeriadosAngola::pascoa(2026)->format('Y-m-d'));
        self::assertSame('2027-03-28', FeriadosAngola::pascoa(2027)->format('Y-m-d'));

        $feriados = FeriadosAngola::doAno(2027);
        self::assertCount(12, $feriados);
        self::assertSame('Carnaval', $feriados['2027-02-09']);
        self::assertSame('Sexta-feira Santa', $feriados['2027-03-26']);
    }
}
