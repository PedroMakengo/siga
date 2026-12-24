<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Fila\Services\OrdemFila;
use PHPUnit\Framework\TestCase;

/** RN-20 */
final class OrdemFilaTest extends TestCase
{
    public function testMarcadosDepoisPrioritariosDepoisOsOutros(): void
    {
        self::assertSame(['m1', 'm2', 'p1', 'w1', 'w2'], $this->ordem([
            $this->senha('w1', 'WALKIN', '08:00'), $this->senha('w2', 'WALKIN', '08:05'), $this->senha('p1', 'WALKIN', '08:50', true),
            $this->senha('m2', 'MARCACAO', '09:00'), $this->senha('m1', 'MARCACAO', '08:45'),
        ]));
    }

    public function testQuemChegouCedoSoPassaSeNaoHouverMaisNinguem(): void
    {
        self::assertSame(['w1', 'cedo1', 'cedo2'], $this->ordem([
            $this->senha('cedo2', 'MARCACAO', '11:00'), $this->senha('cedo1', 'MARCACAO', '10:30'), $this->senha('w1', 'WALKIN', '09:59'),
        ]));
        // Um marcado prioritário não espera pela hora.
        self::assertSame(['p', 'w1'], $this->ordem([$this->senha('w1', 'WALKIN', '08:00'), $this->senha('p', 'MARCACAO', '11:00', true)]));
    }

    public function testACadaQuatroMarcadosPassaUmDosOutros(): void
    {
        $espera = [$this->senha('w1', 'WALKIN', '08:00'), $this->senha('p1', 'WALKIN', '08:30', true)];
        for ($i = 1; $i <= 9; $i++) {
            $espera[] = $this->senha("m{$i}", 'MARCACAO', "09:0{$i}");
        }
        self::assertSame(['m1', 'm2', 'm3', 'm4', 'p1', 'm5', 'm6', 'm7', 'm8', 'w1', 'm9'], $this->ordem($espera));
        self::assertSame(['m1', 'p1', 'm2'], array_slice($this->ordem($espera, 3), 0, 3));
        self::assertSame('p1', $this->ordem($espera, 4)[0]);
    }

    public function testContaOsMarcadosDesdeOUltimoDosOutros(): void
    {
        $m = $this->senha('m', 'MARCACAO', '');
        self::assertSame(0, OrdemFila::seguidos([]));
        self::assertSame(2, OrdemFila::seguidos([$m, $m, $this->senha('w', 'WALKIN', ''), $m]));
        self::assertSame(1, OrdemFila::seguidos([$m, $this->senha('p', 'MARCACAO', '', true), $m]));
    }

    /**
     * @param list<array<string, mixed>> $espera
     * @return list<string>
     */
    private function ordem(array $espera, int $seguidos = 0): array
    {
        return array_column(OrdemFila::ordenar($espera, $seguidos, 4, '10:00'), 'numero');
    }

    /** @return array<string, mixed> */
    private function senha(string $numero, string $tipo, string $ordem, bool $prioritario = false): array
    {
        static $id = 0;

        return ['id' => ++$id, 'numero' => $numero, 'tipo' => $tipo, 'ordem_em' => $ordem, 'prioritario' => (int) $prioritario];
    }
}
