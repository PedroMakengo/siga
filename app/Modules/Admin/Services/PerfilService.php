<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Repetidos;

/**
 * Perfis e permissões (RF-60). Quem gere perfis não pode mudar o seu nem dar permissões que não tem.
 * O Administrador tem sempre todas, para nunca ficar ninguém sem poder corrigir um engano.
 */
final class PerfilService
{
    public const ADMINISTRADOR = 'Administrador';

    /** Mexem em dados de todos os postos: num perfil limitado a postos não serviriam para nada, ou mostrariam demais. */
    public const SO_GLOBAIS = ['servicos.gerir', 'parametros.gerir', 'perfis.gerir', 'modelos.gerir', 'auditoria.ver'];

    /** Grupos do menu (config/menu.php) a que pertencem as permissões, pelo princípio da chave. As outras são de gestão. */
    private const GRUPOS = [
        'atendimento' => ['agenda', 'marcacoes', 'fila'],
        'numeros' => ['dashboard', 'metricas', 'relatorios'],
        'gestao' => [],
        'sistema' => ['parametros', 'perfis', 'modelos', 'auditoria'],
    ];

    public function __construct(private readonly Database $db, private readonly Validator $validator, private readonly AuditoriaService $auditoria)
    {
    }

    /** @return list<array<string, mixed>> cada um com `permissoes` (chaves) e `funcionarios` (quantos o têm) */
    public function listar(): array
    {
        $permissoes = [];
        foreach ($this->db->linhas('SELECT pp.perfil_id, pe.chave FROM perfil_permissoes pp JOIN permissoes pe ON pe.id = pp.permissao_id ORDER BY pe.id') as $l) {
            $permissoes[(int) $l['perfil_id']][] = $l['chave'];
        }

        return array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'funcionarios' => (int) $p['funcionarios'], 'permissoes' => $permissoes[(int) $p['id']] ?? []] + $p, $this->db->linhas(
            "SELECT p.id, p.nome, p.ambito, (SELECT COUNT(*) FROM funcionarios f WHERE f.perfil_id = p.id) AS funcionarios
               FROM perfis p ORDER BY p.ambito, p.id",
        ));
    }

    /** @return array<string, string> chave => descrição */
    public function permissoes(): array
    {
        return array_column($this->db->linhas('SELECT chave, descricao FROM permissoes ORDER BY id'), 'descricao', 'chave');
    }

    /** @return array<string, array<string, string>> grupo do menu => chave => descrição */
    public function grupos(): array
    {
        $grupos = array_fill_keys(array_keys(self::GRUPOS), []);
        foreach ($this->permissoes() as $chave => $descricao) {
            $inicio = strtok($chave, '.');
            $grupo = array_key_first(array_filter(self::GRUPOS, static fn (array $inicios): bool => in_array($inicio, $inicios, true))) ?? 'gestao';
            $grupos[$grupo][$chave] = $descricao;
        }

        return array_filter($grupos);
    }

    /** @param array<string, mixed> $dados nome, ambito, copiar_de @param array<string, mixed> $actor */
    public function criar(array $dados, array $actor): int
    {
        $limpos = $this->validator->validar($dados, ['nome' => 'obrigatorio|texto|min:3|max:50', 'ambito' => 'obrigatorio|em:GLOBAL,POSTO', 'copiar_de' => 'inteiro']);
        $permissoes = $limpos['copiar_de'] === null ? [] : $this->possiveis($this->obter((int) $limpos['copiar_de'])['permissoes'], $limpos['ambito']);
        $this->exigirQueTenha($permissoes, $actor);

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos, $permissoes): int {
            $id = $this->db->inserir('perfis', ['nome' => $limpos['nome'], 'ambito' => $limpos['ambito']]);
            $this->gravar($id, $permissoes);
            $this->auditoria->registar('perfil.criado', 'perfis', $id, null, ['nome' => $limpos['nome'], 'ambito' => $limpos['ambito'], 'permissoes' => $permissoes]);

            return $id;
        }));
    }

    /** @param array<string, mixed> $dados nome */
    public function mudarNome(int $id, array $dados): void
    {
        $perfil = $this->editavel($id);
        $nome = $this->validator->validar($dados, ['nome' => 'obrigatorio|texto|min:3|max:50'])['nome'];
        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $perfil, $nome): void {
            $this->db->actualizar('perfis', $id, ['nome' => $nome]);
            $this->auditoria->registarDiferencas('perfil.actualizado', 'perfis', $id, $perfil, ['nome' => $nome]);
        }));
    }

    public function apagar(int $id): void
    {
        $perfil = $this->editavel($id);
        $this->db->transaccao(function () use ($id, $perfil): void {
            $this->db->linha('SELECT id FROM perfis WHERE id = ? FOR UPDATE', [$id]);
            if ($this->db->valor('SELECT 1 FROM funcionarios WHERE perfil_id = ? LIMIT 1', [$id]) !== false) {
                throw new ErroDominio('PERFIL_EM_USO', t('perfis.em_uso'));
            }
            $this->db->executar('DELETE FROM perfil_permissoes WHERE perfil_id = ?', [$id]);
            $this->db->executar('DELETE FROM perfis WHERE id = ?', [$id]);
            $this->auditoria->registar('perfil.apagado', 'perfis', $id, array_intersect_key($perfil, array_flip(['nome', 'ambito', 'permissoes'])));
        });
    }

    /**
     * A matriz inteira, ou só alguns perfis. Os que não vierem ficam como estão.
     *
     * @param array<string, mixed> $dados `perfis` => id => lista de chaves
     * @param array<string, mixed> $actor
     */
    public function definirPermissoes(array $dados, array $actor): void
    {
        if (!is_array($dados['perfis'] ?? null)) {
            throw new ErroValidacao(['perfis' => [t('validacao.obrigatorio')]]);
        }
        $existentes = array_keys($this->permissoes());
        $this->db->transaccao(function () use ($dados, $actor, $existentes): void {
            $this->db->linhas('SELECT id FROM perfis ORDER BY id FOR UPDATE');
            $perfis = array_column($this->listar(), null, 'id');
            foreach ($dados['perfis'] as $id => $novas) {
                $perfil = $perfis[$id] ?? throw new NaoEncontrado();
                $novas = array_values(array_intersect($existentes, array_filter((array) $novas, is_string(...))));
                if ($this->possiveis($novas, $perfil['ambito']) !== $novas) {
                    throw new ErroDominio('PERMISSAO_GLOBAL', t('perfis.so_globais', ['perfil' => $perfil['nome']]), 422);
                }
                [$dadas, $tiradas] = [array_values(array_diff($novas, $perfil['permissoes'])), array_values(array_diff($perfil['permissoes'], $novas))];
                if ($dadas === [] && $tiradas === []) {
                    continue;
                }
                if ($perfil['nome'] === self::ADMINISTRADOR || (int) $actor['perfil_id'] === $perfil['id']) {
                    throw new ErroDominio('PERFIL_FIXO', t($perfil['nome'] === self::ADMINISTRADOR ? 'perfis.administrador_fixo' : 'perfis.o_seu'), 403);
                }
                $this->exigirQueTenha($dadas, $actor);
                $this->gravar($perfil['id'], $novas);
                $this->auditoria->registar('perfil.permissoes_alteradas', 'perfis', $perfil['id'], ['retiradas' => $tiradas], ['perfil' => $perfil['nome'], 'dadas' => $dadas]);
            }
        }, 3);
    }

    /** @return array<string, mixed> */
    private function obter(int $id): array
    {
        return array_column($this->listar(), null, 'id')[$id] ?? throw new NaoEncontrado();
    }

    /** O nome do Administrador é usado para saber a quem mandar os alertas. @return array<string, mixed> */
    private function editavel(int $id): array
    {
        $perfil = $this->obter($id);

        return $perfil['nome'] === self::ADMINISTRADOR ? throw new ErroDominio('PERFIL_FIXO', t('perfis.administrador_fixo'), 403) : $perfil;
    }

    /** @param list<string> $permissoes @return list<string> */
    private function possiveis(array $permissoes, string $ambito): array
    {
        return $ambito === 'GLOBAL' ? $permissoes : array_values(array_diff($permissoes, self::SO_GLOBAIS));
    }

    /** @param list<string> $permissoes @param array<string, mixed> $actor */
    private function exigirQueTenha(array $permissoes, array $actor): void
    {
        if (array_diff($permissoes, $actor['permissoes']) !== []) {
            throw new ErroDominio('SEM_PERMISSAO', t('perfis.nao_tem'), 403);
        }
    }

    /** @param list<string> $permissoes */
    private function gravar(int $perfil, array $permissoes): void
    {
        $this->db->executar('DELETE FROM perfil_permissoes WHERE perfil_id = ?', [$perfil]);
        foreach ($permissoes as $chave) {
            $this->db->executar('INSERT INTO perfil_permissoes (perfil_id, permissao_id) SELECT ?, id FROM permissoes WHERE chave = ?', [$perfil, $chave]);
        }
    }

    /**
     * @template T
     * @param callable(): T $accao
     * @return T
     */
    private function semRepetidos(callable $accao): mixed
    {
        return Repetidos::traduzir(['perfis.nome' => ['nome', 'perfis.repetido']], $accao);
    }
}
