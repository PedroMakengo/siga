<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Database;
use App\Shared\Exceptions\ErroDominio;

/** Bloqueio temporário após 5 falhas seguidas (RF-04, SDD 11 §11.1). */
final class BloqueioLogin
{
    private const MAXIMO = 5;
    private const MINUTOS = ['utentes' => 15, 'funcionarios' => 30];

    public function __construct(private readonly Database $db)
    {
    }

    /** @param 'utentes'|'funcionarios' $tabela */
    public function exigirLivre(string $tabela, int $id): void
    {
        $segundos = (int) $this->db->valor(
            "SELECT GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), bloqueado_login_ate), 0)) FROM {$tabela} WHERE id = ?",
            [$id],
        );
        if ($segundos > 0) {
            throw new ErroDominio('LOGIN_BLOQUEADO', t('auth.bloqueado', ['minutos' => (int) ceil($segundos / 60)]), 403);
        }
    }

    /**
     * @param 'utentes'|'funcionarios' $tabela
     * @return bool se a conta ficou agora bloqueada
     */
    public function falhou(string $tabela, int $id): bool
    {
        $this->db->executar("UPDATE {$tabela} SET tentativas_login = tentativas_login + 1 WHERE id = ?", [$id]);

        // Recomeça a contagem ao bloquear, para haver outras 5 tentativas quando o bloqueio acabar.
        return $this->db->executar(
            "UPDATE {$tabela} SET tentativas_login = 0, bloqueado_login_ate = NOW() + INTERVAL ? MINUTE
              WHERE id = ? AND tentativas_login >= ?",
            [self::MINUTOS[$tabela], $id, self::MAXIMO],
        )->rowCount() === 1;
    }

    /** @param 'utentes'|'funcionarios' $tabela */
    public function entrou(string $tabela, int $id): void
    {
        $this->db->executar(
            "UPDATE {$tabela} SET tentativas_login = 0, bloqueado_login_ate = NULL, ultimo_login_em = NOW() WHERE id = ?",
            [$id],
        );
    }
}
