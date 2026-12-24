<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Auth\Services\AnonimizacaoService;
use App\Modules\Auth\Services\ContaService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Pagina;

/** Gestão de utentes no backoffice (RF-63). Quem só tem alguns postos só vê quem já marcou neles. */
final class UtenteService
{
    private const CONDICOES = ['suspensos' => 'u.suspenso_ate > NOW()', 'bloqueados' => "u.estado = 'BLOQUEADO'"];
    private const MINIMO = 3;

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly AuditoriaService $auditoria,
        private readonly SessaoRepository $sessoes,
        private readonly ContaService $contas,
        private readonly AnonimizacaoService $anonimizacao,
    ) {
    }

    /**
     * Sem pesquisa nem filtro não mostra ninguém: não há razão para folhear a lista toda.
     *
     * @param array<string, mixed> $filtros q, estado, pagina
     */
    public function pesquisar(array $filtros, Ambito $ambito): ?Pagina
    {
        $q = texto_ou_nulo($filtros['q'] ?? null);
        $estado = (string) texto_ou_nulo($filtros['estado'] ?? null);
        if (($q === null || mb_strlen($q) < self::MINIMO) && !isset(self::CONDICOES[$estado])) {
            return null;
        }
        $onde = "u.estado <> 'ELIMINADO' AND " . self::visivel($ambito);
        $parametros = [];
        $onde .= isset(self::CONDICOES[$estado]) ? ' AND ' . self::CONDICOES[$estado] : '';
        if ($q !== null) {
            $documento = Formatos::documento($q);
            $onde .= ' AND (u.nome_completo LIKE ? OR u.email LIKE ? OR u.numero_documento LIKE ? OR u.telemovel LIKE ?)';
            array_push($parametros, Database::contem($q), Database::contem($q), Database::contem($documento === '' ? $q : $documento), Database::contem(Formatos::telemovel($q)));
        }

        $pagina = Pagina::ler($this->db, 'u.id, u.nome_completo, u.numero_documento, u.telemovel, u.email, u.estado, u.suspenso_ate, u.email_verificado_em,
            (SELECT COUNT(*) FROM marcacoes f WHERE f.utente_id = u.id AND f.estado IN (\'FALTOU\', \'AUSENTE\')) AS faltas', "FROM utentes u WHERE {$onde}", 'u.nome_completo, u.id', $parametros, $filtros['pagina'] ?? 1);

        return $pagina;
    }

    /** @return array<string, int> quantas contas há em cada filtro */
    public function contas(Ambito $ambito): array
    {
        $contas = [];
        foreach (self::CONDICOES as $filtro => $condicao) {
            $contas[$filtro] = (int) $this->db->valor("SELECT COUNT(*) FROM utentes u WHERE u.estado <> 'ELIMINADO' AND {$condicao} AND " . self::visivel($ambito));
        }

        return $contas;
    }

    /** Abrir uma ficha fica na auditoria (SDD 11 §11.4). @return array<string, mixed> */
    public function ficha(int $id, Ambito $ambito): array
    {
        $utente = $this->utente($id, $ambito, 'u.id, u.nome_completo, u.numero_documento, u.nif, u.data_nascimento, u.email, u.telemovel, u.email_verificado_em, u.telemovel_verificado_em, u.suspenso_ate,
            u.estado, u.motivo_bloqueio, u.criado_em, u.ultimo_login_em, (SELECT t.nome FROM tipos_documento t WHERE t.id = u.tipo_documento_id) AS tipo_documento');
        $de = 'FROM marcacoes m JOIN postos p ON p.id = m.posto_id JOIN servicos s ON s.id = m.servico_id LEFT JOIN avaliacoes a ON a.marcacao_id = m.id WHERE m.utente_id = ? AND ' . $ambito->sql('m.posto_id');
        $utente['marcacoes'] = $this->db->linhas("SELECT m.id, m.codigo, m.data, m.hora, m.estado, IF(m.dependente_id IS NULL, NULL, m.nome_snapshot) AS para, s.nome AS servico, p.nome AS posto, a.nota, a.comentario {$de} AND m.estado NOT IN ('RESERVADA', 'EXPIRADA')
            ORDER BY m.data DESC, m.hora DESC, m.id DESC LIMIT 50", [$id]);
        $totais = $this->db->linha("SELECT COUNT(IF(m.estado NOT IN ('RESERVADA', 'EXPIRADA'), 1, NULL)) AS marcacoes, COUNT(IF(m.estado IN ('FALTOU', 'AUSENTE'), 1, NULL)) AS faltas, AVG(a.nota) AS avaliacao {$de}", [$id]) ?? [];
        $utente['totais'] = ['marcacoes' => (int) $totais['marcacoes'], 'faltas' => (int) $totais['faltas'], 'avaliacao' => $totais['avaliacao'] === null ? null : (float) $totais['avaliacao']];
        $this->auditoria->registar('utente.ficha_vista', 'utentes', $id);

        return $utente;
    }

    /** @param array<string, mixed> $dados `motivo` */
    public function bloquear(int $id, array $dados, Ambito $ambito): void
    {
        $this->mudar($id, $dados, $ambito, 'ACTIVO', 'BLOQUEADO', 'utente.bloqueado');
    }

    /** @param array<string, mixed> $dados `motivo` */
    public function desbloquear(int $id, array $dados, Ambito $ambito): void
    {
        $this->mudar($id, $dados, $ambito, 'BLOQUEADO', 'ACTIVO', 'utente.desbloqueado');
    }

    public function reenviarVerificacao(int $id, Ambito $ambito): void
    {
        $utente = $this->utente($id, $ambito, 'u.email, u.email_verificado_em, u.estado');
        if ($utente['email'] === null || $utente['email_verificado_em'] !== null || $utente['estado'] !== 'ACTIVO') {
            throw new ErroDominio('JA_VERIFICADO', t('utente.ja_verificado'));
        }
        $this->contas->reenviarVerificacao($utente['email']);
        $this->auditoria->registar('utente.verificacao_reenviada', 'utentes', $id);
    }

    /** A pessoa pode ter marcações noutros postos, por isso só com acesso a todos. @param array<string, mixed> $dados `motivo` */
    public function anonimizar(int $id, array $dados, Ambito $ambito): void
    {
        $ambito->exigirGlobal();
        $this->anonimizacao->eliminar($id, $this->motivo($dados));
    }

    /** @param array<string, mixed> $dados */
    private function mudar(int $id, array $dados, Ambito $ambito, string $de, string $para, string $accao): void
    {
        $motivo = $this->motivo($dados);
        $this->utente($id, $ambito, 'u.id');
        $this->db->transaccao(function () use ($id, $motivo, $de, $para, $accao): void {
            if ($this->db->executar('UPDATE utentes SET estado = ?, motivo_bloqueio = ? WHERE id = ? AND estado = ?', [$para, $para === 'BLOQUEADO' ? $motivo : null, $id, $de])->rowCount() !== 1) {
                throw new ErroDominio('ESTADO_INVALIDO', t('utente.mudou'));
            }
            if ($para === 'BLOQUEADO') {
                $this->sessoes->terminarDaConta('UTENTE', $id);
            }
            $this->auditoria->registar($accao, 'utentes', $id, ['estado' => $de], ['estado' => $para, 'motivo' => $motivo]);
        });
    }

    /** @param array<string, mixed> $dados */
    private function motivo(array $dados): string
    {
        return $this->validator->validar($dados, ['motivo' => 'obrigatorio|texto|min:3|max:255'])['motivo'];
    }

    /** @return array<string, mixed> */
    private function utente(int $id, Ambito $ambito, string $colunas): array
    {
        return $this->db->linha("SELECT {$colunas} FROM utentes u WHERE u.id = ? AND u.estado <> 'ELIMINADO' AND " . self::visivel($ambito), [$id]) ?? throw new NaoEncontrado();
    }

    public static function visivel(Ambito $ambito): string
    {
        return $ambito->global() ? '1 = 1' : 'EXISTS (SELECT 1 FROM marcacoes m WHERE m.utente_id = u.id AND ' . $ambito->sql('m.posto_id') . ')';
    }
}
