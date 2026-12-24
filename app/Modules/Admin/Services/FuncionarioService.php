<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Auth\Services\FuncionarioAuthService;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Pagina;
use App\Shared\Repetidos;
use App\Shared\Senha;

/**
 * Gestão de funcionários (RF-59). `$actor` é o funcionário com sessão iniciada, com `permissoes` e `postos`.
 *
 * Ninguém pode dar a outro, nem gerir quem tenha, mais permissões do que as suas. Um gestor de posto só gere
 * quem trabalha apenas nos seus postos e não gere funcionários, ou seja, a recepção e os atendentes (SDD 08 §8.1).
 */
final class FuncionarioService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly Validator $validator,
        private readonly AuditoriaService $auditoria,
        private readonly SessaoRepository $sessoes,
        private readonly FuncionarioRepository $contas,
        private readonly FuncionarioAuthService $acesso,
        private readonly NotificacaoService $notificacoes,
        private readonly PerfilService $perfis,
        private readonly FilaRepository $fila,
        private readonly BalcaoService $balcao,
    ) {
    }

    /**
     * @param array<string, mixed> $filtros q, perfil_id, posto_id, estado (inactivos), pagina
     * @param array<string, mixed> $actor
     */
    public function listar(array $filtros, array $actor): Pagina
    {
        [$onde, $parametros] = self::filtrar($filtros, $actor);
        $onde .= ' AND f.activo = ' . (($filtros['estado'] ?? '') === 'inactivos' ? '0' : '1');

        return Pagina::ler(
            $this->db,
            "f.id, f.nome, f.email, f.numero_mecanografico, f.activo, f.ultimo_login_em, f.deve_mudar_senha, p.nome AS perfil, p.ambito,
                (SELECT GROUP_CONCAT(o.nome ORDER BY o.nome SEPARATOR ', ') FROM funcionario_postos x JOIN postos o ON o.id = x.posto_id WHERE x.funcionario_id = f.id) AS postos,
                (SELECT MAX(b.numero) FROM sessoes_balcao sb JOIN balcoes b ON b.id = sb.balcao_id WHERE sb.funcionario_id = f.id AND sb.fim IS NULL AND sb.inicio >= CURDATE()) AS balcao",
            "FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id WHERE {$onde}",
            'f.nome, f.id',
            $parametros,
            $filtros['pagina'] ?? 1,
        );
    }

    /** @param array<string, mixed> $filtros @param array<string, mixed> $actor @return array{activos: int, inactivos: int} */
    public function contas(array $filtros, array $actor): array
    {
        [$onde, $parametros] = self::filtrar($filtros, $actor);
        $total = $this->db->linha("SELECT COALESCE(SUM(f.activo = 1), 0) AS activos, COALESCE(SUM(f.activo = 0), 0) AS inactivos FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id WHERE {$onde}", $parametros) ?? [];

        return ['activos' => (int) ($total['activos'] ?? 0), 'inactivos' => (int) ($total['inactivos'] ?? 0)];
    }

    /** Todos os filtros menos o estado. @param array<string, mixed> $filtros @param array<string, mixed> $actor @return array{string, list<string>} */
    private static function filtrar(array $filtros, array $actor): array
    {
        $onde = self::visivel($actor);
        $parametros = [];
        $q = texto_ou_nulo($filtros['q'] ?? null);
        if ($q !== null) {
            $onde .= ' AND (f.nome LIKE ? OR f.email LIKE ? OR f.numero_mecanografico LIKE ?)';
            array_push($parametros, ...array_fill(0, 3, Database::contem($q)));
        }
        foreach (['perfil_id' => 'f.perfil_id = ?', 'posto_id' => 'EXISTS (SELECT 1 FROM funcionario_postos x WHERE x.funcionario_id = f.id AND x.posto_id = ?)'] as $nome => $sql) {
            if (ctype_digit($valor = (string) texto_ou_nulo($filtros[$nome] ?? null))) {
                $onde .= " AND {$sql}";
                $parametros[] = $valor;
            }
        }

        return [$onde, $parametros];
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> com `postos` e `balcoes` (ids) e `pode_gerir` */
    public function obter(int $id, array $actor): array
    {
        $f = $this->db->linha(
            'SELECT f.id, f.nome, f.email, f.telemovel, f.numero_mecanografico, f.perfil_id, f.activo, f.deve_mudar_senha, f.ultimo_login_em, f.criado_em, f.bloqueado_login_ate,
                    f.dois_fatores_secret IS NOT NULL AS tem_dois_fatores, p.nome AS perfil, p.ambito
               FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id WHERE f.id = ? AND ' . self::visivel($actor),
            [$id],
        ) ?? throw new NaoEncontrado();
        $f['postos'] = $this->ids('SELECT posto_id AS id FROM funcionario_postos WHERE funcionario_id = ? ORDER BY posto_id', $id);
        $f['balcoes'] = $this->contas->balcoes($id);
        $f['pode_gerir'] = $id !== (int) $actor['id'] && isset($this->perfisPossiveis($actor)[(int) $f['perfil_id']])
            && array_filter($f['postos'], static fn (int $posto): bool => !Ambito::de($actor)->permite($posto)) === [];

        return $f;
    }

    /** @param array<string, mixed> $actor @return array<int, array<string, mixed>> perfis que pode atribuir, por id */
    public function perfisPossiveis(array $actor): array
    {
        $global = Ambito::de($actor)->global();

        return array_column(array_filter($this->perfis->listar(), static fn (array $p): bool => array_diff($p['permissoes'], $actor['permissoes']) === []
            && ($global || ($p['ambito'] === 'POSTO' && !in_array('funcionarios.gerir', $p['permissoes'], true)))), null, 'id');
    }

    /** A senha provisória segue por email e tem de ser mudada no primeiro login. @param array<string, mixed> $dados @param array<string, mixed> $actor */
    public function criar(array $dados, array $actor): int
    {
        [$limpos, $postos, $balcoes] = $this->validar($dados, $actor);
        $senha = bin2hex(random_bytes(8));

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos, $postos, $balcoes, $senha): int {
            $id = $this->db->inserir('funcionarios', $limpos + ['senha_hash' => Senha::hash($senha), 'deve_mudar_senha' => 1]);
            $this->definirLugares($id, $postos, $balcoes);
            $this->auditoria->registar('funcionario.criado', 'funcionarios', $id, null, $limpos + ['postos' => $postos, 'balcoes' => $balcoes]);
            $this->avisar('funcionario_boas_vindas', $limpos, $senha);

            return $id;
        }));
    }

    /** @param array<string, mixed> $dados @param array<string, mixed> $actor */
    public function actualizar(int $id, array $dados, array $actor): void
    {
        $antes = $this->gerivel($id, $actor);
        [$limpos, $postos, $balcoes] = $this->validar($dados, $actor);
        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $antes, $limpos, $postos, $balcoes): void {
            $this->db->linha('SELECT id FROM funcionarios WHERE id = ? FOR UPDATE', [$id]);
            $this->db->actualizar('funcionarios', $id, $limpos);
            $this->definirLugares($id, $postos, $balcoes);
            $lista = static fn (array $f): array => ['postos' => implode(', ', $f['postos']), 'balcoes' => implode(', ', $f['balcoes'])];
            $this->auditoria->registarDiferencas('funcionario.actualizado', 'funcionarios', $id, $lista($antes) + $antes, $limpos + $lista(['postos' => $postos, 'balcoes' => $balcoes]));

            $sessao = $this->fila->sessao($id);
            $mudouPerfil = (int) $antes['perfil_id'] !== $limpos['perfil_id'];
            if ($sessao !== null && ($mudouPerfil || !in_array((int) $sessao['posto_id'], $postos, true) || ($balcoes !== [] && !in_array((int) $sessao['balcao_id'], $balcoes, true)))) {
                $this->fecharBalcao($id);
            }
            if ($mudouPerfil) {
                $this->sessoes->terminarDaConta('FUNCIONARIO', $id); // o novo perfil pode exigir o segundo factor
            }
        }));
    }

    /** @param array<string, mixed> $actor */
    public function definirActivo(int $id, bool $activo, array $actor): void
    {
        $this->gerivel($id, $actor);
        $this->db->transaccao(function () use ($id, $activo, $actor): void {
            // Se duas pessoas se desactivarem uma à outra ao mesmo tempo, só a primeira consegue: fica sempre alguém.
            $this->db->linhas('SELECT id FROM funcionarios WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [$id, $actor['id']]);
            if ((int) $this->db->valor('SELECT activo FROM funcionarios WHERE id = ?', [$actor['id']]) !== 1) {
                throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
            }
            if ($this->db->executar('UPDATE funcionarios SET activo = ? WHERE id = ? AND activo <> ?', [(int) $activo, $id, (int) $activo])->rowCount() !== 1) {
                return; // duplo clique
            }
            if (!$activo) {
                if ($this->fila->sessao($id) !== null) {
                    $this->fecharBalcao($id);
                }
                $this->sessoes->terminarDaConta('FUNCIONARIO', $id);
            }
            $this->auditoria->registar($activo ? 'funcionario.activado' : 'funcionario.desactivado', 'funcionarios', $id);
        }, 3);
    }

    /** Nova senha provisória, por email. Também desliga o segundo factor, para quem perdeu o telemóvel. @param array<string, mixed> $actor */
    public function reporAcesso(int $id, array $actor): void
    {
        $f = $this->gerivel($id, $actor);
        if ((int) $f['activo'] !== 1) {
            throw new ErroDominio('ESTADO_INVALIDO', t('funcionario.inactivo'));
        }
        $this->db->transaccao(fn () => $this->avisar('funcionario_acesso_reposto', $f, $this->acesso->repor($f['email'])));
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> */
    private function gerivel(int $id, array $actor): array
    {
        $f = $this->obter($id, $actor);
        if (!$f['pode_gerir']) {
            throw new ErroDominio('SEM_PERMISSAO', t($id === (int) $actor['id'] ? 'funcionario.o_proprio' : 'funcionario.sem_poder'), 403);
        }

        return $f;
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, mixed> $actor
     * @return array{array<string, mixed>, list<int>, list<int>} dados, postos e balcões
     */
    private function validar(array $dados, array $actor): array
    {
        if (is_string($dados['telemovel'] ?? null) && trim($dados['telemovel']) !== '') {
            $dados['telemovel'] = Formatos::telemovel($dados['telemovel']);
        }
        $limpos = $this->validator->validar($dados, [
            'nome' => 'obrigatorio|texto|min:3|max:150',
            'email' => 'obrigatorio|email|max:150',
            'telemovel' => 'telemovel',
            'numero_mecanografico' => 'texto|max:30',
            'perfil_id' => 'obrigatorio|inteiro',
        ]);
        $limpos['perfil_id'] = (int) $limpos['perfil_id'];
        $perfil = $this->perfisPossiveis($actor)[$limpos['perfil_id']] ?? throw new ErroValidacao(['perfil_id' => [t('validacao.em')]]);
        if ($perfil['ambito'] === 'GLOBAL') {
            return [$limpos, [], []]; // já vê todos os postos
        }

        $postos = self::inteiros($dados['postos'] ?? []);
        if ($postos === []) {
            throw new ErroValidacao(['postos' => [t('funcionario.sem_postos')]]);
        }
        $lugares = implode(',', array_fill(0, count($postos), '?'));
        if (count($this->db->linhas("SELECT id FROM postos p WHERE p.id IN ({$lugares}) AND " . Ambito::de($actor)->sql('p.id'), $postos)) !== count($postos)) {
            throw new ErroValidacao(['postos' => [t('validacao.em')]]);
        }
        // Os balcões de um posto que entretanto foi desmarcado vêm no formulário, escondidos.
        $balcoes = self::inteiros($dados['balcoes'] ?? []);
        if ($balcoes !== []) {
            $balcoes = $this->ids('SELECT id FROM balcoes WHERE id IN (' . implode(',', $balcoes) . ") AND posto_id IN ({$lugares}) ORDER BY id", ...$postos);
        }

        return [$limpos, $postos, $balcoes];
    }

    /** @param list<int> $postos @param list<int> $balcoes */
    private function definirLugares(int $id, array $postos, array $balcoes): void
    {
        foreach (['posto' => $postos, 'balcao' => $balcoes] as $nome => $ids) {
            $tabela = $nome === 'posto' ? 'funcionario_postos' : 'funcionario_balcoes';
            $this->db->executar("DELETE FROM {$tabela} WHERE funcionario_id = ?", [$id]);
            foreach ($ids as $outro) {
                $this->db->inserir($tabela, ['funcionario_id' => $id, "{$nome}_id" => $outro]);
            }
        }
    }

    private function fecharBalcao(int $id): void
    {
        try {
            $this->balcao->encerrar($id);
        } catch (ErroDominio $erro) {
            throw $erro->codigo === 'SENHA_ACTIVA' ? new ErroDominio('SENHA_ACTIVA', t('funcionario.a_atender')) : $erro;
        }
    }

    /** @param array<string, mixed> $f */
    private function avisar(string $modelo, array $f, string $senha): void
    {
        $this->notificacoes->enfileirar($modelo, 'EMAIL', (string) $f['email'], ['nome' => (string) $f['nome'], 'email' => (string) $f['email'], 'senha' => $senha,
            'link' => $this->config->get('app.url') . '/admin/entrar']);
    }

    /** Quem só tem alguns postos só vê quem lá trabalha. @param array<string, mixed> $actor */
    private static function visivel(array $actor): string
    {
        $ambito = Ambito::de($actor);

        return $ambito->global() ? '1 = 1'
            : "p.ambito = 'POSTO' AND EXISTS (SELECT 1 FROM funcionario_postos v WHERE v.funcionario_id = f.id AND " . $ambito->sql('v.posto_id') . ')';
    }

    /** @return list<int> */
    private function ids(string $sql, int ...$parametros): array
    {
        return array_map(intval(...), array_column($this->db->linhas($sql, $parametros), 'id'));
    }

    /** @return list<int> */
    private static function inteiros(mixed $lista): array
    {
        $ids = array_filter(is_array($lista) ? $lista : [], static fn (mixed $v): bool => is_scalar($v) && ctype_digit((string) $v) && strlen((string) $v) < 19);
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * @template T
     * @param callable(): T $accao
     * @return T
     */
    private function semRepetidos(callable $accao): mixed
    {
        return Repetidos::traduzir(['funcionarios.email' => ['email', 'funcionario.email_repetido'], 'uq_funcionarios_numero' => ['numero_mecanografico', 'funcionario.numero_repetido']], $accao);
    }
}
