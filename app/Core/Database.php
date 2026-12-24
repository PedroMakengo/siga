<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/** Ligação PDO aberta só quando é precisa. SQL sempre com parâmetros. */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->ligar();
    }

    private function ligar(): PDO
    {
        $c = (array) $this->config->get('database');
        $pdo = new PDO(
            "mysql:host={$c['host']};port={$c['porta']};dbname={$c['nome']};charset=utf8mb4",
            $c['utilizador'],
            $c['senha'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                // Na consola não: um processo longo não partilha a ligação com ninguém.
                PDO::ATTR_PERSISTENT => $c['persistente'] && PHP_SAPI !== 'cli',
            ],
        );
        // O MySQL e o PHP têm de concordar na hora: expirações e prazos dependem disso.
        $fuso = $pdo->prepare('SET time_zone = ?, NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $fuso->execute([date('P')]);
        // Depois de esperar por um trinco, é preciso ver o que os outros gravaram, e não uma imagem tirada antes.
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return $pdo;
    }

    /** @param array<int|string, mixed> $parametros */
    public function executar(string $sql, array $parametros = []): PDOStatement
    {
        $instrucao = $this->pdo()->prepare($sql);
        $instrucao->execute($parametros);

        return $instrucao;
    }

    /**
     * @param array<int|string, mixed> $parametros
     * @return array<string, mixed>|null
     */
    public function linha(string $sql, array $parametros = []): ?array
    {
        return $this->executar($sql, $parametros)->fetch() ?: null;
    }

    /**
     * @param array<int|string, mixed> $parametros
     * @return list<array<string, mixed>>
     */
    public function linhas(string $sql, array $parametros = []): array
    {
        return $this->executar($sql, $parametros)->fetchAll();
    }

    /** @param array<int|string, mixed> $parametros */
    public function valor(string $sql, array $parametros = []): mixed
    {
        return $this->executar($sql, $parametros)->fetchColumn();
    }

    /**
     * Os nomes da tabela e das colunas vêm sempre do código, nunca do pedido.
     *
     * @param array<string, mixed> $dados
     */
    public function inserir(string $tabela, array $dados): int
    {
        $colunas = implode(', ', array_keys($dados));
        $lugares = implode(', ', array_fill(0, count($dados), '?'));
        $this->executar("INSERT INTO {$tabela} ({$colunas}) VALUES ({$lugares})", array_values($dados));

        return (int) $this->pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $dados */
    public function actualizar(string $tabela, int $id, array $dados): void
    {
        $campos = implode(', ', array_map(static fn (string $coluna): string => "{$coluna} = ?", array_keys($dados)));
        $this->executar("UPDATE {$tabela} SET {$campos} WHERE id = ?", [...array_values($dados), $id]);
    }

    /** Padrão de LIKE para "contém", com os caracteres especiais escapados. */
    public static function contem(string $texto): string
    {
        return '%' . addcslashes($texto, '%_\\') . '%';
    }

    /**
     * @template T
     * @param callable(self): T $accao
     * @param int $tentativas quantas vezes corre, se o MySQL a desfizer por impasse
     * @return T
     */
    public function transaccao(callable $accao, int $tentativas = 1): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $accao($this); // já dentro de outra: é essa que confirma ou desfaz
        }
        $pdo->beginTransaction();
        try {
            $resultado = $accao($this);
            $pdo->commit();

            return $resultado;
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($tentativas > 1 && $erro instanceof PDOException && ($erro->errorInfo[1] ?? null) === 1213) {
                return $this->transaccao($accao, $tentativas - 1);
            }
            throw $erro;
        }
    }

    /**
     * Corre a acção de verdade e desfaz tudo, para saber o que ela faria.
     *
     * @template T
     * @param callable(self): T $accao
     * @return T
     */
    public function simular(callable $accao): mixed
    {
        $pdo = $this->pdo();
        $dentro = $pdo->inTransaction();
        $dentro ? $pdo->exec('SAVEPOINT simulacao') : $pdo->beginTransaction();
        try {
            return $accao($this);
        } finally {
            if ($pdo->inTransaction()) {
                $dentro ? $pdo->exec('ROLLBACK TO SAVEPOINT simulacao') : $pdo->rollBack();
            }
        }
    }
}
