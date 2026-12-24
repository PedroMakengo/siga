<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/** Aplica, por ordem, os ficheiros database/migrations/NNN_*.sql que ainda não correram. */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $pasta)
    {
    }

    /** @return list<string> migrações aplicadas agora */
    public function migrar(): array
    {
        $this->db->pdo()->exec('CREATE TABLE IF NOT EXISTS migracoes (
            nome VARCHAR(150) PRIMARY KEY,
            aplicada_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB');

        $aplicadas = [];
        foreach ($this->pendentes() as $nome) {
            foreach (self::separar((string) file_get_contents("{$this->pasta}/{$nome}")) as $i => $sql) {
                try {
                    $this->db->pdo()->exec($sql);
                } catch (Throwable $erro) {
                    // O MySQL confirma cada CREATE/ALTER sozinho, por isso não há rollback possível.
                    throw new RuntimeException(
                        "Falhou {$nome}, instrução " . ($i + 1) . ': ' . $erro->getMessage(),
                        previous: $erro,
                    );
                }
            }
            $this->db->executar('INSERT INTO migracoes (nome) VALUES (?)', [$nome]);
            $aplicadas[] = $nome;
        }

        return $aplicadas;
    }

    /** @return list<string> */
    public function pendentes(): array
    {
        $feitas = array_column($this->db->linhas('SELECT nome FROM migracoes'), 'nome');
        $ficheiros = array_map(basename(...), glob("{$this->pasta}/*.sql") ?: []);
        sort($ficheiros);

        return array_values(array_diff($ficheiros, $feitas));
    }

    /**
     * Separa as instruções: cada uma termina com `;` no fim da linha.
     *
     * @return list<string>
     */
    public static function separar(string $sql): array
    {
        $semComentarios = (string) preg_replace('/--[^\n]*/', '', $sql);
        $partes = preg_split('/;[ \t\r]*(?:\n|$)/', $semComentarios) ?: [];

        return array_values(array_filter(array_map(trim(...), $partes), static fn (string $p): bool => $p !== ''));
    }
}
