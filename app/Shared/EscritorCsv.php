<?php

declare(strict_types=1);

namespace App\Shared;

use DateTimeImmutable;
use RuntimeException;

/** CSV que o Excel em português abre com um duplo clique: ponto e vírgula, vírgula decimal e UTF-8 com BOM. */
final class EscritorCsv
{
    /** @var resource */
    private $ficheiro;

    public function __construct(string $destino)
    {
        $this->ficheiro = fopen($destino, 'wb') ?: throw new RuntimeException('Não foi possível criar o CSV.');
        fwrite($this->ficheiro, "\xEF\xBB\xBF");
    }

    /** @param array<int|string, mixed> $valores */
    public function linha(array $valores): void
    {
        fputcsv($this->ficheiro, array_map(self::celula(...), array_values($valores)), ';', '"', '', "\r\n");
    }

    public function fechar(): void
    {
        fclose($this->ficheiro);
    }

    private static function celula(mixed $valor): string
    {
        return match (true) {
            $valor instanceof DateTimeImmutable => $valor->format($valor->format('His') === '000000' ? 'd/m/Y' : 'd/m/Y H:i:s'),
            is_float($valor) => str_replace('.', ',', (string) round($valor, 2)),
            // Um texto começado assim seria executado como fórmula ao abrir o ficheiro.
            is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) === 1 => "'{$valor}",
            default => (string) $valor,
        };
    }
}
