<?php

declare(strict_types=1);

namespace App\Modules\Auth\Repositories;

use App\Core\Database;

/** Tokens de uso único. Só o SHA-256 é guardado. */
final class TokenRepository
{
    private const TENTATIVAS_OTP = 5;

    public function __construct(private readonly Database $db)
    {
    }

    /** Cria um token e anula os anteriores do mesmo tipo. Devolve o valor em claro. */
    public function criar(int $utente, string $tipo, int $minutos): string
    {
        $claro = $tipo === 'OTP_SMS' ? sprintf('%06d', random_int(0, 999999)) : bin2hex(random_bytes(32));
        $this->anular($utente, $tipo);
        $this->db->executar(
            'INSERT INTO tokens (utente_id, tipo, token_hash, expira_em) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)',
            [$utente, $tipo, hash('sha256', $claro), $minutos],
        );

        return $claro;
    }

    /** Gasta o token e devolve o utente, ou null se não existir, já tiver sido usado ou tiver expirado. */
    public function gastar(string $claro, string $tipo): ?int
    {
        $token = $this->db->linha(
            'SELECT id, utente_id FROM tokens WHERE token_hash = ? AND tipo = ? AND utente_id IS NOT NULL',
            [hash('sha256', $claro), $tipo],
        );

        return $token !== null && $this->marcarUsado((int) $token['id']) ? (int) $token['utente_id'] : null;
    }

    /** O código é curto, por isso só vale para o próprio utente e tem um máximo de tentativas. */
    public function gastarOtp(int $utente, string $codigo): bool
    {
        $token = $this->db->linha(
            "SELECT id, token_hash FROM tokens WHERE utente_id = ? AND tipo = 'OTP_SMS' AND usado_em IS NULL
              ORDER BY id DESC LIMIT 1",
            [$utente],
        );
        // A tentativa é contada antes de comparar, para pedidos simultâneos não passarem do limite.
        if ($token === null || $this->db->executar(
            'UPDATE tokens SET tentativas = tentativas + 1 WHERE id = ? AND tentativas < ?',
            [$token['id'], self::TENTATIVAS_OTP],
        )->rowCount() !== 1) {
            return false;
        }

        return hash_equals((string) $token['token_hash'], hash('sha256', $codigo)) && $this->marcarUsado((int) $token['id']);
    }

    public function anular(int $utente, string $tipo): void
    {
        $this->db->executar(
            'UPDATE tokens SET usado_em = NOW() WHERE utente_id = ? AND tipo = ? AND usado_em IS NULL',
            [$utente, $tipo],
        );
    }

    private function marcarUsado(int $id): bool
    {
        return $this->db->executar(
            'UPDATE tokens SET usado_em = NOW() WHERE id = ? AND usado_em IS NULL AND expira_em > NOW()',
            [$id],
        )->rowCount() === 1;
    }
}
