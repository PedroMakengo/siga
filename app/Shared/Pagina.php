<?php

declare(strict_types=1);

namespace App\Shared;

use App\Core\Database;

/** Uma página de resultados. */
final class Pagina
{
    public const POR_PAGINA = 20;

    /** @param list<array<string, mixed>> $linhas */
    private function __construct(public readonly array $linhas, public readonly int $actual, public readonly int $total)
    {
    }

    /**
     * @param string $de tudo a partir do FROM, incluindo o WHERE
     * @param array<int, mixed> $parametros
     */
    public static function ler(Database $db, string $colunas, string $de, string $ordem, array $parametros, mixed $pagina): self
    {
        $total = (int) $db->valor("SELECT COUNT(*) {$de}", $parametros);
        $ultima = max(1, (int) ceil($total / self::POR_PAGINA));
        $actual = min($ultima, max(1, is_scalar($pagina) ? (int) $pagina : 1));
        $salto = ($actual - 1) * self::POR_PAGINA;

        return new self(
            $db->linhas("SELECT {$colunas} {$de} ORDER BY {$ordem} LIMIT " . self::POR_PAGINA . " OFFSET {$salto}", $parametros),
            $actual,
            $total,
        );
    }

    public function ultima(): int
    {
        return max(1, (int) ceil($this->total / self::POR_PAGINA));
    }

    /** @return array{pagina: int, por_pagina: int, total: int} */
    public function meta(): array
    {
        return ['pagina' => $this->actual, 'por_pagina' => self::POR_PAGINA, 'total' => $this->total];
    }
}
