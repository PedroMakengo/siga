<?php

declare(strict_types=1);

namespace App\Modules\Auth\Repositories;

use App\Core\Database;

final class UtenteRepository
{
    /** Tudo menos o hash da senha, que só sai pelos métodos que precisam dele. */
    private const COLUNAS = 'u.id, u.nome_completo, u.tipo_documento_id, u.numero_documento, u.nif, u.data_nascimento,
        u.email, u.telemovel, u.email_verificado_em, u.telemovel_verificado_em, u.suspenso_ate, u.estado, u.consentiu_saude_em';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function activo(int $id): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . " FROM utentes u WHERE u.id = ? AND u.estado = 'ACTIVO'", [$id]);
    }

    /** @return array<string, mixed>|null */
    public function porEmail(string $email): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' FROM utentes u WHERE u.email = ?', [$email]);
    }

    /** @return array<string, mixed>|null */
    public function credenciais(string $email): ?array
    {
        return $this->db->linha(
            'SELECT id, senha_hash, estado, tentativas_login, bloqueado_login_ate FROM utentes WHERE email = ?',
            [$email],
        );
    }

    public function senhaHash(int $id): string
    {
        return (string) $this->db->valor('SELECT senha_hash FROM utentes WHERE id = ?', [$id]);
    }

    /** @return array{id: int, estado: string}|null */
    public function porDocumento(int $tipo, string $numero): ?array
    {
        return $this->db->linha('SELECT id, estado FROM utentes WHERE tipo_documento_id = ? AND numero_documento = ?', [$tipo, $numero]);
    }

    /** Só a quem ainda não tem: devolve false se já tiver. */
    public function acrescentarEmail(int $id, string $email): bool
    {
        return $this->db->executar("UPDATE utentes SET email = ? WHERE id = ? AND email IS NULL AND estado = 'ACTIVO'", [$email, $id])->rowCount() === 1;
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados): int
    {
        $this->db->executar(
            'INSERT INTO utentes (nome_completo, tipo_documento_id, numero_documento, nif, data_nascimento, email, telemovel, senha_hash, aceitou_termos_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$dados['nome_completo'], $dados['tipo_documento_id'], $dados['numero_documento'], $dados['nif'],
                $dados['data_nascimento'], $dados['email'], $dados['telemovel'], $dados['senha_hash']],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * Um telemóvel diferente tem de ser verificado outra vez.
     *
     * @param array<string, mixed> $dados
     */
    public function actualizar(int $id, array $dados): void
    {
        $this->db->executar(
            'UPDATE utentes SET nome_completo = ?, tipo_documento_id = ?, numero_documento = ?, nif = ?, data_nascimento = ?,
                    telemovel_verificado_em = IF(telemovel = ?, telemovel_verificado_em, NULL), telemovel = ?
              WHERE id = ?',
            [$dados['nome_completo'], $dados['tipo_documento_id'], $dados['numero_documento'], $dados['nif'],
                $dados['data_nascimento'], $dados['telemovel'], $dados['telemovel'], $id],
        );
    }

    /** Fica a data da primeira vez. Devolve false se já tinha consentido. */
    public function consentir(int $id): bool
    {
        return $this->db->executar('UPDATE utentes SET consentiu_saude_em = NOW() WHERE id = ? AND consentiu_saude_em IS NULL', [$id])->rowCount() === 1;
    }

    public function definirSenha(int $id, string $hash): void
    {
        $this->db->executar(
            'UPDATE utentes SET senha_hash = ?, tentativas_login = 0, bloqueado_login_ate = NULL WHERE id = ?',
            [$hash, $id],
        );
    }

    public function marcarEmailVerificado(int $id): void
    {
        $this->db->executar('UPDATE utentes SET email_verificado_em = COALESCE(email_verificado_em, NOW()) WHERE id = ?', [$id]);
    }

    public function marcarTelemovelVerificado(int $id): void
    {
        $this->db->executar('UPDATE utentes SET telemovel_verificado_em = NOW() WHERE id = ?', [$id]);
    }

    public function documentoExiste(int $tipo, string $numero): bool
    {
        return $this->db->valor(
            'SELECT 1 FROM utentes WHERE tipo_documento_id = ? AND numero_documento = ?',
            [$tipo, $numero],
        ) !== false;
    }

    /** @return list<array{id: int, codigo: string, nome: string, regex_validacao: ?string}> */
    public function tiposDocumento(): array
    {
        return $this->db->linhas('SELECT id, codigo, nome, regex_validacao FROM tipos_documento WHERE activo = 1 ORDER BY id');
    }

    /** RN-11: apaga as contas por verificar há mais de 7 dias. Devolve quantas. */
    public function apagarNaoVerificadas(): int
    {
        return $this->db->transaccao(static function (Database $db): int {
            $ids = array_column($db->linhas(
                'SELECT id FROM utentes u WHERE email_verificado_em IS NULL AND criado_em < NOW() - INTERVAL 7 DAY
                    AND NOT EXISTS (SELECT 1 FROM marcacoes m WHERE m.utente_id = u.id) FOR UPDATE',
            ), 'id');
            if ($ids === []) {
                return 0;
            }
            $lugares = implode(',', array_fill(0, count($ids), '?'));
            foreach (['tokens', 'sessoes', 'notificacoes'] as $tabela) {
                $db->executar("DELETE FROM {$tabela} WHERE utente_id IN ({$lugares})", $ids);
            }

            return $db->executar("DELETE FROM utentes WHERE id IN ({$lugares})", $ids)->rowCount();
        });
    }
}
