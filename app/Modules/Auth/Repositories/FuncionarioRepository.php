<?php

declare(strict_types=1);

namespace App\Modules\Auth\Repositories;

use App\Core\Database;

final class FuncionarioRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null com as listas `permissoes` (chaves), `postos` (ids) e `tipos` desses postos */
    public function activo(int $id): ?array
    {
        $funcionario = $this->db->linha(
            'SELECT f.id, f.nome, f.email, f.perfil_id, f.deve_mudar_senha, p.nome AS perfil, p.ambito,
                    f.dois_fatores_secret IS NOT NULL AS tem_dois_fatores
               FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id WHERE f.id = ? AND f.activo = 1',
            [$id],
        );
        if ($funcionario === null) {
            return null;
        }
        $funcionario['permissoes'] = array_column($this->db->linhas(
            'SELECT pe.chave FROM perfil_permissoes pp JOIN permissoes pe ON pe.id = pp.permissao_id WHERE pp.perfil_id = ?',
            [$funcionario['perfil_id']],
        ), 'chave');
        $postos = $this->db->linhas('SELECT fp.posto_id, p.tipo FROM funcionario_postos fp JOIN postos p ON p.id = fp.posto_id WHERE fp.funcionario_id = ?', [$id]);
        $funcionario['postos'] = array_map(intval(...), array_column($postos, 'posto_id'));
        $funcionario['tipos'] = array_values(array_unique(array_column($postos, 'tipo')));

        return $funcionario;
    }

    /** @return list<int> balcões que pode abrir. Vazio = todos os dos seus postos */
    public function balcoes(int $id): array
    {
        return array_map(intval(...), array_column($this->db->linhas('SELECT balcao_id FROM funcionario_balcoes WHERE funcionario_id = ? ORDER BY balcao_id', [$id]), 'balcao_id'));
    }

    /** Quem é médico, com os serviços que faz (RF-75, RF-76). @return array{id: int, funcionario: int, servicos: list<int>}|null */
    public function medico(int $funcionario): ?array
    {
        $id = $this->db->valor('SELECT id FROM profissionais WHERE funcionario_id = ? AND activo = 1', [$funcionario]);

        return $id === false ? null : ['id' => (int) $id, 'funcionario' => $funcionario,
            'servicos' => array_map(intval(...), array_column($this->db->linhas('SELECT servico_id FROM profissional_servicos WHERE profissional_id = ? ORDER BY servico_id', [$id]), 'servico_id'))];
    }

    /** @return array<string, mixed>|null */
    public function credenciais(string $email): ?array
    {
        return $this->db->linha(self::CREDENCIAIS . ' WHERE f.email = ? AND f.activo = 1', [$email]);
    }

    /** @return array<string, mixed>|null */
    public function credenciaisPorId(int $id): ?array
    {
        return $this->db->linha(self::CREDENCIAIS . ' WHERE f.id = ? AND f.activo = 1', [$id]);
    }

    private const CREDENCIAIS = 'SELECT f.id, f.nome, f.email, f.senha_hash, f.dois_fatores_secret, f.tentativas_login,
        f.bloqueado_login_ate, p.ambito FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id';

    public function definirSenha(int $id, string $hash, bool $deveMudar = false): void
    {
        $this->db->executar(
            'UPDATE funcionarios SET senha_hash = ?, deve_mudar_senha = ?, tentativas_login = 0, bloqueado_login_ate = NULL WHERE id = ?',
            [$hash, (int) $deveMudar, $id],
        );
    }

    public function definirDoisFatores(int $id, ?string $segredo): void
    {
        $this->db->executar(
            'UPDATE funcionarios SET dois_fatores_secret = ?, dois_fatores_ultimo_passo = NULL WHERE id = ?',
            [$segredo, $id],
        );
    }

    /** Falso se este código, ou um mais recente, já foi usado. */
    public function gastarPasso(int $id, int $passo): bool
    {
        return $this->db->executar(
            'UPDATE funcionarios SET dois_fatores_ultimo_passo = ?
              WHERE id = ? AND (dois_fatores_ultimo_passo IS NULL OR dois_fatores_ultimo_passo < ?)',
            [$passo, $id, $passo],
        )->rowCount() === 1;
    }

    /** @return list<array{nome: string, email: string}> */
    public function administradores(): array
    {
        return $this->db->linhas(
            "SELECT f.nome, f.email FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id
              WHERE p.nome = 'Administrador' AND f.activo = 1",
        );
    }
}
