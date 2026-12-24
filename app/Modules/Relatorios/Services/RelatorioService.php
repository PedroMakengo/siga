<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Services;

use App\Core\Database;
use App\Core\View;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\Grafico;
use App\Modules\Metricas\Services\Indicadores;
use App\Modules\Metricas\Services\MetricasService;
use App\Shared\Ambito;
use App\Shared\EscritorCsv;
use App\Shared\EscritorXlsx;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Pdf;
use DateTimeImmutable;
use Generator;

/** Relatórios exportáveis (SDD 10 §10.4). */
final class RelatorioService
{
    /** tipo => [formatos, permissão além de `relatorios.exportar`] */
    public const TIPOS = [
        'agenda' => [['pdf', 'xlsx'], 'agenda.ver'],
        'atendimentos' => [['xlsx', 'csv'], null],
        'postos' => [['pdf', 'xlsx'], null],
        'funcionarios' => [['xlsx'], 'funcionarios.gerir'],
        'medicos' => [['xlsx'], 'funcionarios.gerir'],
        'faltas' => [['xlsx'], 'utentes.ver'],
        'mensal' => [['pdf'], null],
    ];
    private const LOTE = 5000;
    private const REINCIDENTE = 2;

    public function __construct(private readonly Database $db, private readonly MetricasService $metricas, private readonly View $view)
    {
    }

    /**
     * @param array<string, mixed> $dados o pedido: datas, posto, serviço, e `data` ou `mes` nos relatórios de um dia ou de um mês
     * @param array<string, mixed> $funcionario
     */
    public function filtro(string $tipo, string $formato, array $dados, array $funcionario): Filtro
    {
        [$formatos, $permissao] = self::TIPOS[$tipo] ?? throw new NaoEncontrado();
        if (!in_array($formato, $formatos, true)) {
            throw new NaoEncontrado();
        }
        if ($permissao !== null && !in_array($permissao, $funcionario['permissoes'], true)) {
            throw new ErroDominio('SEM_PERMISSAO', t('erro.403'), 403);
        }
        $ambito = Ambito::de($funcionario);
        if ($tipo === 'agenda') {
            $dados['de'] = $dados['ate'] = texto_ou_nulo($dados['data'] ?? null) ?? date('Y-m-d');
        } elseif ($tipo === 'mensal') {
            $mes = texto_ou_nulo($dados['mes'] ?? null) ?? date('Y-m', (int) strtotime('first day of last month'));
            if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D', $mes) !== 1) {
                throw new ErroValidacao(['mes' => [t('validacao.mes')]]);
            }
            $dados['de'] = "{$mes}-01";
            $dados['ate'] = date('Y-m-t', (int) strtotime("{$mes}-01"));
        }
        $filtro = Filtro::ler($dados, $ambito);
        if ($tipo === 'agenda' && $filtro->posto === null) {
            throw new ErroValidacao(['posto_id' => [t('validacao.obrigatorio')]]);
        }

        return $filtro;
    }

    /** Só este relatório tem uma linha por senha, e pode ser muito grande. */
    public function linhas(string $tipo, Filtro $filtro): int
    {
        if ($tipo !== 'atendimentos') {
            return 0;
        }
        [$onde, $parametros] = $filtro->sql('s');

        return (int) $this->db->valor("SELECT COUNT(*) FROM senhas s JOIN postos p ON p.id = s.posto_id WHERE {$onde}", $parametros);
    }

    public function gravar(string $tipo, string $formato, Filtro $filtro, string $destino): void
    {
        if ($formato === 'pdf') {
            file_put_contents($destino, $this->pdf($tipo, $filtro));

            return;
        }
        $folhas = $this->folhas($tipo, $filtro);
        if ($formato === 'csv') {
            $csv = new EscritorCsv($destino);
            $folha = reset($folhas);
            $csv->linha(array_keys($folha['colunas']));
            foreach ($folha['linhas'] as $linha) {
                $csv->linha($linha);
            }
            $csv->fechar();

            return;
        }
        $xlsx = new EscritorXlsx($destino);
        foreach ($folhas as $nome => $folha) {
            $xlsx->folha($nome, $folha['colunas']);
            foreach ($folha['linhas'] as $linha) {
                $xlsx->linha($linha);
            }
        }
        $xlsx->fechar();
    }

    public function nome(string $tipo, string $formato, Filtro $filtro): string
    {
        return "siga-{$tipo}-{$filtro->de}" . ($filtro->de === $filtro->ate ? '' : "-a-{$filtro->ate}") . ".{$formato}";
    }

    public function pdf(string $tipo, Filtro $filtro): string
    {
        $periodo = $filtro->de === $filtro->ate ? Formatos::dia($filtro->de) : t('relatorio.de_a', ['de' => self::curta($filtro->de), 'ate' => self::curta($filtro->ate)]);
        $dados = ['titulo' => t("relatorio.{$tipo}"), 'periodo' => $periodo];
        if ($tipo === 'agenda') {
            $posto = $this->db->linha('SELECT p.nome, p.codigo, p.tipo, e.nome AS entidade FROM postos p JOIN entidades e ON e.id = p.entidade_id WHERE p.id = ?', [$filtro->posto]) ?? throw new NaoEncontrado();

            return Pdf::criar($this->view->pagina('relatorios/agenda', $dados + ['posto' => $posto, 'marcacoes' => $this->agenda($filtro)], null), 'landscape');
        }
        if ($tipo === 'postos') {
            $anterior = array_column($this->metricas->rede($filtro->anterior()), 'kpi', 'id');

            return Pdf::criar($this->view->pagina('relatorios/postos', $dados + ['postos' => $this->metricas->rede($filtro), 'anterior' => $anterior], null));
        }

        return Pdf::criar($this->view->pagina('relatorios/mensal', $dados + $this->mensal($filtro), null));
    }

    /** @return array<string, array{colunas: array<string, int>, linhas: iterable<array<int, mixed>>}> nome da folha => conteúdo */
    private function folhas(string $tipo, Filtro $filtro): array
    {
        return match ($tipo) {
            'agenda' => [t('relatorio.agenda') => [
                'colunas' => self::colunas(['hora' => 8, 'codigo' => 20, 'nome' => 32, 'documento' => 18, 'servico' => 34, 'estado' => 16] + ['observacoes' => 40]),
                'linhas' => array_map(static fn (array $m): array => [substr($m['hora'], 0, 5), $m['codigo'], $m['nome'], $m['documento'], $m['servico'], t("estado.{$m['estado']}"), $m['observacoes']], $this->agenda($filtro)),
            ]],
            'atendimentos' => [t('relatorio.folha_senhas') => [
                'colunas' => self::colunas(['data' => 12, 'posto' => 28, 'servico' => 34, 'senha' => 9, 'tipo' => 16, 'codigo' => 20, 'estado' => 16, 'prioritario' => 11, 'marcada' => 17, 'chegada' => 17, 'chamada' => 17,
                    'inicio' => 17, 'fim' => 17, 'espera_min' => 13, 'atendimento_min' => 18, 'balcao' => 9, 'funcionario' => 26, 'avaliacao' => 10]),
                'linhas' => $this->atendimentos($filtro),
            ]],
            'postos' => $this->folhasPostos($filtro),
            'funcionarios' => [t('relatorio.funcionarios') => [
                'colunas' => self::colunas(['funcionario' => 30, 'posto' => 32, 'dias' => 8, 'atendidos' => 11, 'atendimento_min' => 18, 'horas_balcao' => 16, 'horas_pausa' => 15, 'por_hora' => 14]),
                'linhas' => array_map(static fn (array $f): array => [$f['nome'], $f['postos'], $f['dias'], $f['atendidos'], $f['atendimento'], (float) $f['horas'], (float) $f['pausa_horas'], $f['produtividade']], $this->metricas->funcionarios($filtro)),
            ]],
            'medicos' => [t('relatorio.medicos') => [
                'colunas' => self::colunas(['medico' => 30, 'especialidade' => 26, 'marcacoes' => 11, 'atendidos' => 11, 'faltas_pct' => 12, 'ocupacao_pct' => 14, 'espera_min' => 13, 'atendimento_min' => 18, 'avaliacao' => 10]),
                'linhas' => array_map(static fn (array $m): array => [$m['nome'], $m['especialidade'], $m['marcacoes'], $m['atendidos'], $m['faltas'], $m['ocupacao'], $m['espera'], $m['atendimento'], $m['nota']], $this->metricas->medicos($filtro)),
            ]],
            'faltas' => $this->folhasFaltas($filtro),
            default => throw new NaoEncontrado(),
        };
    }

    /** @return list<array<string, mixed>> */
    private function agenda(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sql('m');

        // RF-80: as observações de uma clínica não saem em papel nem em ficheiros.
        return array_map(static fn (array $m): array => ['documento' => Formatos::documentoOculto($m['documento']), 'observacoes' => de_saude($m['tipo']) ? null : $m['observacoes']] + $m, $this->db->linhas(
            "SELECT m.hora, m.codigo, m.nome_snapshot AS nome, m.documento_snapshot AS documento, CONCAT_WS(' · ', s.nome, pr.nome) AS servico, m.estado, m.observacoes, p.tipo
               FROM marcacoes m JOIN postos p ON p.id = m.posto_id JOIN servicos s ON s.id = m.servico_id LEFT JOIN profissionais pr ON pr.id = m.profissional_id
              WHERE {$onde} AND m.estado NOT IN ('RESERVADA', 'EXPIRADA', 'CANCELADA') ORDER BY m.hora, s.nome, m.id",
            $parametros,
        ));
    }

    /** Lê por lotes, para não ter tudo em memória. @return Generator<int, list<mixed>> */
    private function atendimentos(Filtro $filtro): Generator
    {
        [$onde, $parametros] = $filtro->sql('s');
        $quando = static fn (?string $t): ?DateTimeImmutable => $t === null ? null : new DateTimeImmutable($t);
        [$dia, $ultimo] = [$filtro->de, 0];
        do {
            $lote = $this->db->linhas(
                "SELECT s.id, s.data, p.nome AS posto, sv.nome AS servico, s.numero, s.tipo, m.codigo, s.estado, s.prioritario, m.data AS data_marcada, m.hora, s.emitida_em, s.chamada_em, s.ordem_em, s.transferida_de,
                        s.inicio_atendimento_em, s.fim_atendimento_em, b.numero AS balcao, f.nome AS funcionario, a.nota
                   FROM senhas s JOIN postos p ON p.id = s.posto_id JOIN servicos sv ON sv.id = s.servico_id LEFT JOIN marcacoes m ON m.id = s.marcacao_id
                   LEFT JOIN balcoes b ON b.id = s.balcao_id LEFT JOIN funcionarios f ON f.id = s.funcionario_id LEFT JOIN avaliacoes a ON a.marcacao_id = m.id
                  WHERE {$onde} AND (s.data, s.id) > (?, ?) ORDER BY s.data, s.id LIMIT " . self::LOTE,
                [...$parametros, $dia, $ultimo],
            );
            foreach ($lote as $s) {
                $espera = $s['chamada_em'] === null || $s['transferida_de'] !== null ? null : max(0, strtotime($s['chamada_em']) - strtotime($s['ordem_em'])) / 60;
                $duracao = $s['inicio_atendimento_em'] === null || $s['fim_atendimento_em'] === null ? null : (strtotime($s['fim_atendimento_em']) - strtotime($s['inicio_atendimento_em'])) / 60;
                yield [$quando($s['data']), $s['posto'], $s['servico'], $s['numero'], t("relatorio.tipo_{$s['tipo']}"), $s['codigo'], t("relatorio.senha_{$s['estado']}"), (int) $s['prioritario'] === 1 ? t('relatorio.sim') : null,
                    $s['hora'] === null ? null : $quando("{$s['data_marcada']} {$s['hora']}"), $quando($s['emitida_em']), $quando($s['chamada_em']), $quando($s['inicio_atendimento_em']), $quando($s['fim_atendimento_em']),
                    $espera === null ? null : (float) $espera, $duracao === null ? null : (float) $duracao, $s['balcao'], $s['funcionario'], $s['nota'] === null ? null : (int) $s['nota']];
                [$dia, $ultimo] = [$s['data'], $s['id']];
            }
        } while (count($lote) === self::LOTE);
    }

    /** @return array<string, array{colunas: array<string, int>, linhas: list<array<int, mixed>>}> */
    private function folhasPostos(Filtro $filtro): array
    {
        $colunas = self::colunas(['codigo_posto' => 10, 'posto' => 30, 'provincia' => 18]);
        foreach (array_keys(Indicadores::LISTA) as $chave) {
            $colunas[t("kpi.{$chave}") . self::unidade($chave)] = 18;
        }
        $colunas += self::colunas(['primeira_vaga' => 18]);
        $folhas = [];
        foreach ([t('relatorio.folha_periodo') => $filtro, t('relatorio.folha_anterior') => $filtro->anterior()] as $nome => $periodo) {
            $linhas = array_map(static fn (array $p): array => [$p['codigo'], $p['nome'], $p['provincia'], ...array_map(
                static fn (string $chave): float|int|null => Indicadores::LISTA[$chave][0] === 'numero' ? (int) $p['kpi'][$chave] : $p['kpi'][$chave],
                array_keys(Indicadores::LISTA),
            ), $periodo === $filtro ? $p['vaga_dias'] : null], $this->metricas->rede($periodo));
            $folhas[$nome] = ['colunas' => $colunas, 'linhas' => $linhas];
        }

        return $folhas;
    }

    /** @return array<string, array{colunas: array<string, int>, linhas: list<array<int, mixed>>}> */
    private function folhasFaltas(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sql('d');
        $totais = $this->db->linhas("SELECT p.nome AS posto, s.nome AS servico, SUM(d.marcacoes) AS marcacoes, SUM(d.por_atender) AS por_atender, SUM(d.faltas) AS faltas, SUM(d.ausentes) AS ausentes, SUM(d.canceladas) AS canceladas
            FROM metricas_diarias d JOIN postos p ON p.id = d.posto_id JOIN servicos s ON s.id = d.servico_id WHERE {$onde} GROUP BY p.id, p.nome, s.id, s.nome HAVING marcacoes > 0 ORDER BY p.nome, s.nome", $parametros);
        [$onde, $parametros] = $filtro->sql('m');
        $pessoas = $this->db->linhas("SELECT u.nome_completo, u.numero_documento, COUNT(*) AS faltas, MAX(m.data) AS ultima, u.suspenso_ate FROM marcacoes m JOIN postos p ON p.id = m.posto_id JOIN utentes u ON u.id = m.utente_id
            WHERE {$onde} AND m.estado IN ('FALTOU', 'AUSENTE') AND u.estado <> 'ELIMINADO' GROUP BY u.id HAVING faltas >= " . self::REINCIDENTE . ' ORDER BY faltas DESC, ultima DESC, u.id', $parametros);

        return [
            t('relatorio.faltas') => [
                'colunas' => self::colunas(['posto' => 30, 'servico' => 34, 'marcacoes' => 11, 'faltas' => 9, 'faltas_pct' => 12, 'ausentes' => 24, 'canceladas' => 12, 'canceladas_pct' => 15]),
                'linhas' => array_map(static function (array $l): array {
                    $kpi = Indicadores::calcular($l);

                    return [$l['posto'], $l['servico'], (int) $l['marcacoes'], (int) $l['faltas'], $kpi['faltas'], (int) $l['ausentes'], (int) $l['canceladas'], $kpi['cancelamento']];
                }, $totais),
            ],
            t('relatorio.folha_reincidentes') => [
                'colunas' => self::colunas(['nome' => 32, 'documento' => 18, 'faltas' => 9, 'ultima_falta' => 14, 'suspenso_ate' => 14]),
                'linhas' => array_map(static fn (array $u): array => [$u['nome_completo'], Formatos::documentoOculto($u['numero_documento']), (int) $u['faltas'], new DateTimeImmutable($u['ultima']),
                    $u['suspenso_ate'] !== null && $u['suspenso_ate'] > date('Y-m-d H:i:s') ? new DateTimeImmutable(substr($u['suspenso_ate'], 0, 10)) : null], $pessoas),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function mensal(Filtro $filtro): array
    {
        $dias = $this->metricas->series($filtro, 'dia');
        $semanas = $this->metricas->series($filtro, 'semana');
        $postos = $this->metricas->ranking($filtro, 'posto');
        $kpi = static fn (string $chave): array => array_values(array_map(static fn (array $d): ?float => $d['kpi'][$chave], $dias));
        $rotulos = array_map(static fn (string $d): string => substr($d, 8), array_keys($dias));

        return [
            'resumo' => $this->metricas->resumo($filtro),
            'postos' => $postos,
            'servicos' => $this->metricas->ranking($filtro, 'servico'),
            'posto' => $filtro->posto === null ? null : ($postos[0]['nome'] ?? null),
            'graficos' => [
                'atendimentos' => [Grafico::colunas($rotulos, [t('kpi.atendimentos') => $kpi('atendimentos')]), []],
                'espera' => [Grafico::linhas($rotulos, [t('kpi.espera') => $kpi('espera'), t('kpi.espera_p90') => $kpi('espera_p90')]), [t('kpi.espera'), t('kpi.espera_p90')]],
                'estados' => [Grafico::colunas(array_map(self::curta(...), array_keys($semanas)), $estados = self::estados($semanas), 'numero', true), array_keys($estados)],
            ],
        ];
    }

    /**
     * Desfecho das marcações, para as barras empilhadas.
     *
     * @param array<string, array<string, mixed>> $series
     * @return array<string, list<int>>
     */
    public static function estados(array $series): array
    {
        $soma = static fn (string ...$colunas): array => array_values(array_map(static fn (array $l): int => (int) array_sum(array_map(static fn (string $c): int => (int) ($l[$c] ?? 0), $colunas)), $series));

        return [t('metricas.atendidas') => $soma('marcacoes_atendidas'), t('metricas.faltas') => $soma('faltas', 'ausentes'), t('metricas.canceladas') => $soma('canceladas'), t('metricas.por_atender') => $soma('por_atender')];
    }

    public static function curta(string $data): string
    {
        return date('d/m/Y', (int) strtotime($data));
    }

    private static function unidade(string $chave): string
    {
        return ['pct' => ' (%)', 'min' => ' (min)', 'dias' => ' (dias)'][Indicadores::LISTA[$chave][0]] ?? '';
    }

    /** @param array<string, int> $colunas chave do texto => largura @return array<string, int> */
    private static function colunas(array $colunas): array
    {
        $novas = [];
        foreach ($colunas as $chave => $largura) {
            $novas[t("coluna.{$chave}")] = $largura;
        }

        return $novas;
    }
}
