<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Services;

use App\Core\Database;
use App\Shared\EscritorCsv;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Pagina;
use DateTimeImmutable;

/** Consulta e exportação da auditoria (RF-67). Só lê: ninguém altera nem apaga registos. */
final class ConsultaAuditoria
{
    public const MAXIMO = 20000;
    public const ACTORES = ['FUNCIONARIO', 'UTENTE', 'SISTEMA'];

    /** entidade => acções. Cada uma tem um texto `accao.*` em lang/pt.php. */
    public const ACCOES = [
        'marcacoes' => ['marcacao.confirmada', 'marcacao.feita_no_posto', 'marcacao.reagendada', 'marcacao.cancelada', 'marcacao.movida', 'marcacao.vista', 'marcacao.observacoes_vistas', 'fila.checkin', 'fila.senha_atrasada'],
        'senhas' => ['fila.senha_presencial', 'fila.transferida', 'fila.prioridade'],
        'utentes' => ['conta.criada', 'conta.criada_no_posto', 'conta.login', 'conta.login_bloqueado', 'conta.email_verificado', 'conta.telemovel_verificado', 'conta.perfil_alterado', 'conta.senha_alterada', 'conta.senha_redefinida', 'conta.dados_exportados',
            'conta.consentimento_dado', 'conta.consentimento_retirado', 'conta.dependente_criado', 'conta.dependente_alterado', 'conta.dependente_removido',
            'utente.ficha_vista', 'utente.identificado', 'utente.email_acrescentado', 'utente.bloqueado', 'utente.desbloqueado', 'utente.suspenso', 'utente.suspensao_levantada', 'utente.verificacao_reenviada', 'utente.eliminado'],
        'sessoes' => ['conta.sessao_terminada'],
        'funcionarios' => ['funcionario.criado', 'funcionario.actualizado', 'funcionario.activado', 'funcionario.desactivado', 'funcionario.login', 'funcionario.login_bloqueado', 'funcionario.senha_alterada', 'funcionario.acesso_reposto',
            'funcionario.dois_fatores_activado'],
        'profissionais' => ['profissional.criado', 'profissional.actualizado', 'profissional.activado', 'profissional.desactivado', 'profissional.horario_alterado'],
        'perfis' => ['perfil.criado', 'perfil.actualizado', 'perfil.permissoes_alteradas', 'perfil.apagado'],
        'postos' => ['posto.criado', 'posto.actualizado', 'posto.activado', 'posto.desactivado', 'posto.horario_alterado', 'posto.servicos_alterados', 'painel.endereco_gerado', 'painel.endereco_revogado', 'aparelho.endereco_gerado', 'aparelho.endereco_revogado'],
        'balcoes' => ['balcao.criado', 'balcao.actualizado', 'balcao.activado', 'balcao.desactivado', 'balcao.substituido'],
        'entidades' => ['entidade.criado', 'entidade.actualizado', 'entidade.activado', 'entidade.desactivado'],
        'servicos' => ['servico.criado', 'servico.actualizado', 'servico.activado', 'servico.desactivado'],
        'categorias_servico' => ['categoria.criado', 'categoria.actualizado', 'categoria.apagado'],
        'bloqueios' => ['bloqueio.criado', 'bloqueio.apagado'],
        'feriados' => ['feriado.criado', 'feriado.actualizado', 'feriado.apagado'],
        'parametros' => ['parametros.alterados'],
        'modelos_notificacao' => ['modelo.alterado', 'modelo.reposto'],
        'relatorios' => ['relatorio.exportado'],
        'auditoria' => ['auditoria.exportada'],
    ];
    private const DIAS = 7;
    private const LOTE = 1000;
    private const COLUNAS = "a.id, a.criado_em, a.actor_tipo, a.actor_id, COALESCE(f.nome, u.nome_completo) AS actor, a.accao, a.entidade, a.entidade_id, a.dados_antes, a.dados_depois, INET6_NTOA(a.ip) AS ip, a.user_agent";
    private const DE = "FROM auditoria a LEFT JOIN funcionarios f ON a.actor_tipo = 'FUNCIONARIO' AND f.id = a.actor_id LEFT JOIN utentes u ON a.actor_tipo = 'UTENTE' AND u.id = a.actor_id";

    public function __construct(private readonly Database $db, private readonly AuditoriaService $auditoria)
    {
    }

    /**
     * Sem datas, são os últimos 7 dias. As datas inválidas dão erro; os outros filtros desconhecidos são ignorados, tal como uma acção que não é da entidade escolhida.
     *
     * @param array<string, mixed> $dados de, ate, actor_tipo, actor (nome ou email), entidade, entidade_id, accao
     * @return array{de: string, ate: string, actor_tipo: string, actor: string, entidade: string, entidade_id: string, accao: string}
     */
    public static function filtros(array $dados): array
    {
        $ate = self::data($dados, 'ate') ?? new DateTimeImmutable('today');
        $de = self::data($dados, 'de') ?? $ate->modify('-' . (self::DIAS - 1) . ' days');
        if ($de > $ate) {
            throw new ErroValidacao(['de' => [t('metricas.datas_trocadas')]]);
        }
        $texto = static fn (string $nome): string => texto_ou_nulo($dados[$nome] ?? null) ?? '';
        $um = static fn (string $nome, array $possiveis): string => in_array($texto($nome), $possiveis, true) ? $texto($nome) : '';
        $id = $texto('entidade_id');
        $entidade = $um('entidade', array_keys(self::ACCOES));

        return ['de' => $de->format('Y-m-d'), 'ate' => $ate->format('Y-m-d'), 'actor_tipo' => $um('actor_tipo', self::ACTORES), 'actor' => $texto('actor'),
            'entidade' => $entidade, 'entidade_id' => ctype_digit($id) && strlen($id) < 19 ? $id : '', 'accao' => $um('accao', self::ACCOES[$entidade] ?? array_merge(...array_values(self::ACCOES)))];
    }

    /** @param array<string, string> $f */
    public function listar(array $f, mixed $pagina = 1): Pagina
    {
        [$onde, $parametros] = self::condicao($f);

        return Pagina::ler($this->db, self::COLUNAS, self::DE . " WHERE {$onde}", 'a.id DESC', $parametros, $pagina);
    }

    /** Exportar também fica registado. @param array<string, string> $f */
    public function exportar(array $f): string
    {
        [$onde, $parametros] = self::condicao($f);
        if ((int) $this->db->valor('SELECT COUNT(*) ' . self::DE . " WHERE {$onde}", $parametros) > self::MAXIMO) {
            throw new ErroDominio('DEMASIADAS_LINHAS', t('auditoria.demasiadas', ['n' => self::MAXIMO]), 422);
        }
        $destino = (string) tempnam(sys_get_temp_dir(), 'siga');
        try {
            $csv = new EscritorCsv($destino);
            $csv->linha(array_map(static fn (string $c): string => t("auditoria.{$c}"), ['quando', 'quem', 'nome', 'accao', 'sobre', 'numero', 'antes', 'depois', 'ip', 'aparelho']));
            $ultimo = PHP_INT_MAX;
            do {
                $lote = $this->db->linhas('SELECT ' . self::COLUNAS . ' ' . self::DE . " WHERE {$onde} AND a.id < ? ORDER BY a.id DESC LIMIT " . self::LOTE, [...$parametros, $ultimo]);
                foreach ($lote as $l) {
                    $csv->linha([new DateTimeImmutable($l['criado_em']), t("auditoria.actor_{$l['actor_tipo']}"), $l['actor'], self::nomeDaAccao($l['accao']), self::nomeDaEntidade($l['entidade']), $l['entidade_id'],
                        $l['dados_antes'], $l['dados_depois'], $l['ip'], $l['user_agent']]);
                    $ultimo = (int) $l['id'];
                }
            } while (count($lote) === self::LOTE);
            $csv->fechar();
            $this->auditoria->registar('auditoria.exportada', 'auditoria', null, null, array_filter($f, static fn (string $v): bool => $v !== ''));

            return (string) file_get_contents($destino);
        } finally {
            unlink($destino);
        }
    }

    /** O código aparece como está se for de uma versão mais antiga. */
    public static function nomeDaAccao(string $accao): string
    {
        return in_array($accao, array_merge(...array_values(self::ACCOES)), true) ? t("accao.{$accao}") : $accao;
    }

    public static function nomeDaEntidade(string $entidade): string
    {
        return isset(self::ACCOES[$entidade]) ? t("auditoria.de_{$entidade}") : $entidade;
    }

    /** @param array<string, string> $f @return array{string, list<string>} */
    private static function condicao(array $f): array
    {
        $onde = 'a.criado_em >= ? AND a.criado_em < ? + INTERVAL 1 DAY';
        $parametros = [$f['de'], $f['ate']];
        foreach (['actor_tipo', 'entidade', 'entidade_id', 'accao'] as $coluna) {
            if ($f[$coluna] !== '') {
                $onde .= " AND a.{$coluna} = ?";
                $parametros[] = $f[$coluna];
            }
        }
        if ($f['actor'] !== '') {
            $onde .= " AND ((a.actor_tipo = 'FUNCIONARIO' AND a.actor_id IN (SELECT id FROM funcionarios WHERE nome LIKE ? OR email LIKE ?))
                OR (a.actor_tipo = 'UTENTE' AND a.actor_id IN (SELECT id FROM utentes WHERE nome_completo LIKE ? OR email LIKE ?)))";
            array_push($parametros, ...array_fill(0, 4, Database::contem($f['actor'])));
        }

        return [$onde, $parametros];
    }

    /** @param array<string, mixed> $dados */
    private static function data(array $dados, string $campo): ?DateTimeImmutable
    {
        $texto = texto_ou_nulo($dados[$campo] ?? null);
        if ($texto === null) {
            return null;
        }
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);

        return $data !== false && $data->format('Y-m-d') === $texto ? $data : throw new ErroValidacao([$campo => [t('validacao.data')]]);
    }
}
