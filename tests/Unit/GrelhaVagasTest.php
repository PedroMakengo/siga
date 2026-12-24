<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Disponibilidade\Services\GrelhaVagas;
use PHPUnit\Framework\TestCase;

final class GrelhaVagasTest extends TestCase
{
    public function testRn08PassoIgualADuracaoECapacidadeIgualAosBalcoes(): void
    {
        $horas = GrelhaVagas::calcular([['08:00', '09:00'], ['13:30', '14:10']], 15, 0, null, static fn (): int => 3);

        self::assertSame(['08:00', '08:15', '08:30', '08:45', '13:30', '13:45'], array_keys($horas), 'o que não cabe no intervalo não é oferecido');
        self::assertSame('09:00', $horas['08:45']['fim']);
        self::assertSame([3, 3, 3, 3, 3, 3], array_column($horas, 'capacidade'));
    }

    public function testRn21QuotaDistribuidaPeloDia(): void
    {
        $capacidades = array_column(GrelhaVagas::calcular([['08:00', '10:30']], 15, 20, null, static fn (): int => 1), 'capacidade');
        self::assertSame(8, array_sum($capacidades));
        self::assertGreaterThan(0, array_sum(array_slice($capacidades, 5)), 'a tarde não pode ficar sem lugares');
        self::assertLessThanOrEqual(1, max($capacidades));

        self::assertSame(0, array_sum(array_column(GrelhaVagas::calcular([['08:00', '10:30']], 15, 100, null, static fn (): int => 1), 'capacidade')));
    }

    public function testTectoDiarioAplicaSeAntesDaQuota(): void
    {
        $soma = static fn (int $quota, ?int $maximo): int => array_sum(array_column(
            GrelhaVagas::calcular([['08:00', '12:00']], 15, $quota, $maximo, static fn (): int => 2),
            'capacidade',
        ));
        self::assertSame(10, $soma(0, 10));
        self::assertSame(8, $soma(20, 10));
        self::assertSame(32, $soma(0, 500));
    }

    public function testNuncaDaMaisLugaresDoQueBalcoesEmCadaHora(): void
    {
        $balcoes = static fn (string $inicio): int => (int) substr($inicio, 3, 2) % 4;
        foreach ([[0, null], [20, null], [33, 17], [99, 5]] as [$quota, $maximo]) {
            foreach (GrelhaVagas::calcular([['08:00', '15:30']], 7, $quota, $maximo, $balcoes) as $inicio => $hora) {
                self::assertGreaterThanOrEqual(0, $hora['capacidade']);
                self::assertLessThanOrEqual($balcoes($inicio), $hora['capacidade'], $inicio);
            }
        }
    }
}
