<?php

declare(strict_types=1);

namespace App\Modules\Auth\Repositories;

use App\Core\Contexto;
use App\Core\Database;

final class SessaoRepository
{
    private const COLUNA = ['UTENTE' => 'utente_id', 'FUNCIONARIO' => 'funcionario_id'];

    public function __construct(private readonly Database $db)
    {
    }

    public function criar(string $tipo, int $conta, string $hash, bool $lembrar, int $minutos, Contexto $contexto): void
    {
        $this->db->executar(
            'INSERT INTO sessoes (' . self::COLUNA[$tipo] . ', token_hash, lembrar, ip, user_agent, expira_em)
             VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)',
            [$conta, $hash, (int) $lembrar, $contexto->ipBinario(), $contexto->userAgent, $minutos],
        );
    }

    /** @return array{id: int, conta_id: int}|null */
    public function valida(string $tipo, string $hash): ?array
    {
        $coluna = self::COLUNA[$tipo];

        return $this->db->linha(
            "SELECT id, {$coluna} AS conta_id FROM sessoes
              WHERE token_hash = ? AND {$coluna} IS NOT NULL AND terminada_em IS NULL AND expira_em > NOW()",
            [$hash],
        );
    }

    /** Adia o fim por inactividade, no máximo uma escrita por minuto. Com "lembrar-me" o prazo é fixo. */
    public function renovar(int $id, int $minutos): void
    {
        $this->db->executar(
            'UPDATE sessoes SET ultima_actividade_em = NOW(),
                    expira_em = IF(lembrar = 1, expira_em, NOW() + INTERVAL ? MINUTE)
              WHERE id = ? AND ultima_actividade_em < NOW() - INTERVAL 1 MINUTE',
            [$minutos, $id],
        );
    }

    public function terminar(int $id): void
    {
        $this->db->executar('UPDATE sessoes SET terminada_em = NOW() WHERE id = ? AND terminada_em IS NULL', [$id]);
    }

    public function terminarDaConta(string $tipo, int $conta, ?int $excepto = null): void
    {
        $this->db->executar(
            'UPDATE sessoes SET terminada_em = NOW()
              WHERE ' . self::COLUNA[$tipo] . ' = ? AND id <> ? AND terminada_em IS NULL',
            [$conta, $excepto ?? 0],
        );
    }

    public function terminarUmaDoUtente(int $id, int $utente): bool
    {
        return $this->db->executar(
            'UPDATE sessoes SET terminada_em = NOW() WHERE id = ? AND utente_id = ? AND terminada_em IS NULL',
            [$id, $utente],
        )->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> */
    public function activasDoUtente(int $utente): array
    {
        return $this->db->linhas(
            'SELECT id, user_agent, ultima_actividade_em FROM sessoes
              WHERE utente_id = ? AND terminada_em IS NULL AND expira_em > NOW() ORDER BY ultima_actividade_em DESC',
            [$utente],
        );
    }
}
