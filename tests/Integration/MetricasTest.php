<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Metricas\Services\AgregadorService;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\MetricasService;
use App\Modules\Metricas\Services\ProcuraService;
use App\Modules\Metricas\Services\TempoRealService;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Modules\Relatorios\Services\AgendaDiariaService;
use App\Modules\Relatorios\Services\ExportacaoService;
use App\Modules\Relatorios\Services\RelatorioService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use ZipArchive;

/** Indicadores contra uma contagem feita à mão (CA-11), relatórios (CA-12) e exportações. */
final class MetricasTest extends CasoComBase
{
    use ConfiguraPosto;

    private const DIA = '2026-03-10';

    private Ambito $global;
    private int $atendente;
    private int $utente;
    private int $sequencia = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->atendente = $this->funcionario('Atendente', 'a@siga.test');
        $this->utente = $this->db->inserir('utentes', ['nome_completo' => 'Rosa Teste', 'tipo_documento_id' => 1, 'numero_documento' => '009999991LA041', 'data_nascimento' => '1990-01-01',
            'email' => 'rosa@siga.test', 'telemovel' => '+244923999991', 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
    }

    public function testCa11IndicadoresIguaisAContagemManual(): void
    {
        $this->diaDeTeste();
        $this->agregar();
        $kpi = $this->kpi();
        $esperado = [
            'atendimentos' => 4.0,            // 08:00, 08:15, a transferida e a sem marcação
            'com_marcacao' => 75.0,           // 3 de 4
            'ocupacao' => 60.0,               // 6 não canceladas em 10 vagas; as 5 bloqueadas não contam
            'faltas' => 20.0,                 // 1 de 5: fora a cancelada e a que está por atender
            'cancelamento' => 100 / 7,
            'espera' => 17.4,                 // 5 + 15 + 2 + 5 + 60 em 5 pessoas
            'espera_p90' => 60.0,
            'atendimento' => 12.5,            // 15 + 10 + 20 + 5 em 4
            'pontualidade' => 75.0,           // a das 08:15 foi chamada 15 minutos depois
            'resolucao' => 75.0,
            'produtividade' => 4 / 1.5,       // sem o quarto de hora de pausa
            'satisfacao' => 3.5,
            'respostas' => 200 / 3,
            'antecedencia' => 4.0,
            'procura' => 4.0,
        ];
        foreach ($esperado as $chave => $valor) {
            self::assertEqualsWithDelta($valor, $kpi[$chave], 0.001, $chave);
        }

        // Voltar a calcular não soma outra vez.
        $this->agregar();
        self::assertEquals($kpi, $this->kpi());

        $f = $this->metricas()->funcionarios($this->filtro());
        self::assertSame([$this->atendente, 4], [$f[0]['id'], $f[0]['atendidos']]);
        self::assertEqualsWithDelta([12.5, 1.5, 0.25], [$f[0]['atendimento'], $f[0]['horas'], $f[0]['pausa_horas']], 0.001);
        self::assertSame([1 => [8 => 7, 9 => 0]], $this->metricas()->porHora($this->filtro()));   // 6 marcadas e 1 sem marcação, à terça

        $ranking = $this->metricas()->ranking($this->filtro(), 'servico');
        self::assertSame([$this->servico, 7, 1], [$ranking[0]['id'], $ranking[0]['marcacoes'], $ranking[0]['walkins']]);
    }

    public function testPeriodosSomamEmVezDeFazerMediaDasMedias(): void
    {
        // 1 pessoa esperou 60 minutos num dia, 3 esperaram 0 no outro: a média é 15 e não 30.
        $this->senha('WALKIN', 'CONCLUIDA', null, '08:00', '09:00', '09:00', '09:10', self::DIA);
        foreach (['08:00', '08:01', '08:02'] as $h) {
            $this->senha('WALKIN', 'CONCLUIDA', null, $h, $h, $h, '08:30', '2026-03-11');
        }
        $this->agregar('2026-03-10', '2026-03-11');
        $dois = $this->filtro('2026-03-10', '2026-03-11');
        self::assertEqualsWithDelta(15.0, $this->metricas()->resumo($dois)['espera']['valor'], 0.001);

        // O período anterior tem os mesmos dias, e a série tem todos.
        $so = $this->filtro('2026-03-11', '2026-03-11');
        self::assertEqualsWithDelta(60.0, $this->metricas()->resumo($so)['espera']['anterior'], 0.001);
        $series = $this->metricas()->series($this->filtro('2026-03-09', '2026-03-11'), 'dia');
        self::assertSame(['2026-03-09', '2026-03-10', '2026-03-11'], array_keys($series));
        self::assertNull($series['2026-03-09']['kpi']['espera']);
        self::assertSame(['2026-03-09'], array_keys($this->metricas()->series($dois, 'semana')));
        self::assertSame(['2026-03-01'], array_keys($this->metricas()->series($dois, 'mes')));
    }

    public function testFiltroRespeitaOAmbito(): void
    {
        $this->diaDeTeste();
        $this->agregar();
        $doOutro = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto + 1000]]);
        self::assertSame(0.0, $this->metricas()->resumo(Filtro::ler(['de' => self::DIA, 'ate' => self::DIA], $doOutro))['atendimentos']['valor']);
        self::assertSame([], $this->metricas()->rede(Filtro::ler(['de' => self::DIA, 'ate' => self::DIA], $doOutro)));
        foreach ([['de' => '2026-13-01', 'ate' => self::DIA], ['de' => self::DIA, 'ate' => '2026-03-09'], ['de' => '2024-01-01', 'ate' => self::DIA]] as $mau) {
            try {
                Filtro::ler($mau, $this->global);
                self::fail('Devia recusar ' . json_encode($mau));
            } catch (ErroValidacao) {
            }
        }
        $this->expectException(NaoEncontrado::class);
        Filtro::ler(['posto_id' => (string) $this->posto], $doOutro);
    }

    public function testRedeAlertaFaltaDeVagas(): void
    {
        $this->db->executar('UPDATE postos SET activo = (id = ?)', [$this->posto]);
        $rede = $this->metricas()->rede($this->filtro());
        self::assertSame([$this->posto, null, true], [(int) $rede[0]['id'], $rede[0]['vaga_dias'], $rede[0]['alerta']]);
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => self::dia(3), 'hora_inicio' => '08:00', 'hora_fim' => '08:15', 'capacidade' => 1]);
        $rede = $this->metricas()->rede($this->filtro());
        self::assertSame([3, false], [$rede[0]['vaga_dias'], $rede[0]['alerta']]);
    }

    public function testProcuraContaPorDiaEMotivo(): void
    {
        $p = App::contentor()->get(ProcuraService::class);
        $p->semVagas($this->posto, $this->servico);
        $p->semVagas($this->posto, $this->servico);
        $p->semQuota($this->posto, $this->servico);
        self::assertSame(['SEM_VAGAS' => 2, 'SEM_QUOTA' => 1], array_map(intval(...), array_column($this->db->linhas('SELECT motivo, total FROM procura_nao_satisfeita ORDER BY motivo'), 'total', 'motivo')));
    }

    public function testTempoReal(): void
    {
        $hoje = date('Y-m-d');
        $agora = date('H:i', time() - 600);
        $this->db->inserir('sessoes_balcao', ['funcionario_id' => $this->atendente, 'balcao_id' => $this->balcoes[0], 'inicio' => date('Y-m-d H:i:s', time() - 60)]);
        $this->senha('WALKIN', 'EM_ESPERA', null, $agora, null, null, null, $hoje);
        $r = App::contentor()->get(TempoRealService::class)->hoje([$this->posto => 'Posto de teste']);
        self::assertSame([1, 1, 2, 0], [$r['em_espera'], $r['balcoes_abertos'], $r['balcoes'], $r['atendidos']]);
        self::assertEqualsWithDelta(10, $r['espera'], 1);
        self::assertSame(['livre', 'fechado'], array_column($r['lista'], 'estado'));
        self::assertSame([], array_column($r['alertas'], 'tipo'), '10 minutos ainda estão dentro da meta');
        self::assertSame([1, 1], [$r['servicos'][0]['em_espera'], $r['servicos'][0]['balcoes']]);
        self::assertSame(0, App::contentor()->get(TempoRealService::class)->hoje([])['marcados']);
    }

    public function testTempoRealAvisaDoQuePrecisaDeAtencao(): void
    {
        $servico = App::contentor()->get(TempoRealService::class);
        $avisos = fn (array $postos): array => array_column($servico->hoje($postos)['alertas'], 'tipo');
        $so = [$this->posto => 'Posto de teste'];
        $this->senha('WALKIN', 'EM_ESPERA', null, date('H:i', time() - 1800), null, null, null, date('Y-m-d'));
        self::assertSame(['sem_balcao', 'espera'], $avisos($so));

        $this->db->inserir('sessoes_balcao', ['funcionario_id' => $this->atendente, 'balcao_id' => $this->balcoes[0], 'inicio' => date('Y-m-d H:i:s', time() - 60)]);
        self::assertSame(['espera'], $avisos($so));
        $this->db->executar('DELETE FROM balcao_servicos WHERE balcao_id = ?', [$this->balcoes[0]]);
        self::assertSame(['servico', 'espera'], $avisos($so));

        $outro = (int) $this->db->valor('SELECT id FROM postos WHERE id <> ? LIMIT 1', [$this->posto]);
        $r = $servico->hoje([$outro => 'Outro'] + $so);
        self::assertSame([$this->posto, 1, 1], [$r['postos'][0]['id'], $r['postos'][0]['em_espera'], $r['postos'][0]['abertos']]);
        self::assertSame([], $r['lista']);
    }

    public function testCa12RelatoriosComDadosCorrectos(): void
    {
        $this->diaDeTeste();
        $this->agregar();
        $periodo = ['de' => self::DIA, 'ate' => self::DIA];
        $folha = $this->xlsx('atendimentos', $periodo);
        self::assertCount(8, $folha, 'cabeçalho e 7 senhas');
        self::assertSame(['Posto de teste', 'Serviço de teste', 'Concluída'], [$folha[1][1], $folha[1][2], $folha[1][6]]);
        self::assertEqualsWithDelta([5.0, 15.0], [(float) $folha[1][13], (float) $folha[1][14]], 0.001);

        $faltas = $this->xlsx('faltas', $periodo);
        self::assertSame(['Posto de teste', 'Serviço de teste', '7', '1', '20'], array_slice($faltas[1], 0, 5));
        self::assertSame('4', $this->xlsx('funcionarios', $periodo)[1][3]);
        $postos = array_column($this->xlsx('postos', $periodo), null, 1);
        self::assertSame(['4', '75'], array_slice($postos['Posto de teste'], 3, 2));
        self::assertCount(7, $this->xlsx('agenda', ['data' => self::DIA, 'posto_id' => (string) $this->posto]), 'sem a cancelada nem a expirada');

        $csv = $this->exportar('atendimentos', 'csv', $periodo);
        self::assertSame(8, substr_count(trim($csv), "\n") + 1);
        foreach ([['agenda', ['data' => self::DIA, 'posto_id' => (string) $this->posto]], ['postos', $periodo], ['mensal', ['mes' => '2026-03']]] as [$tipo, $dados]) {
            self::assertStringStartsWith('%PDF', $this->exportar($tipo, 'pdf', $dados), $tipo);
        }
        self::assertGreaterThan(0, (int) $this->db->valor("SELECT COUNT(*) FROM auditoria WHERE accao = 'relatorio.exportado'"));
    }

    public function testRelatoriosRespeitamPermissoes(): void
    {
        $r = App::contentor()->get(RelatorioService::class);
        $semNada = ['ambito' => 'GLOBAL', 'permissoes' => ['relatorios.exportar']];
        foreach (['agenda', 'funcionarios', 'faltas'] as $tipo) {
            try {
                $r->filtro($tipo, 'xlsx', ['posto_id' => (string) $this->posto], $semNada);
                self::fail("{$tipo} devia ser recusado");
            } catch (ErroDominio $erro) {
                self::assertSame(403, $erro->http);
            }
        }
        foreach ([['mensal', 'xlsx'], ['outro', 'pdf']] as [$tipo, $formato]) {
            try {
                $r->filtro($tipo, $formato, [], $semNada);
                self::fail('Devia dar 404');
            } catch (NaoEncontrado) {
            }
        }
        $this->expectException(ErroValidacao::class);
        $r->filtro('mensal', 'pdf', ['mes' => '2026-13'], $semNada);
    }

    public function testExportacaoGrandeFicaParaOCron(): void
    {
        $this->diaDeTeste();
        $gestor = $this->funcionario('Gestor de estabelecimento', 'g@siga.test');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $gestor, 'posto_id' => $this->posto]);
        $s = $this->exportacoes(3);
        $quem = App::contentor()->get(FuncionarioRepository::class)->activo($gestor);
        self::assertNull($s->pedir('atendimentos', 'csv', ['de' => self::DIA, 'ate' => self::DIA], $quem));
        self::assertSame('PENDENTE', $s->doFuncionario($gestor)[0]['estado']);
        self::assertSame(1, $s->gerarPendentes());
        self::assertSame(0, $s->gerarPendentes());
        $e = $s->doFuncionario($gestor)[0];
        self::assertSame('PRONTA', $e['estado']);
        $ficheiro = $s->ficheiro((int) $e['id'], $gestor)['caminho'];
        self::assertStringContainsString('Posto de teste', (string) file_get_contents($ficheiro));
        self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM notificacoes WHERE modelo_chave = 'exportacao_pronta' AND destino = 'g@siga.test'"));
        try {
            $s->ficheiro((int) $e['id'], $this->atendente);
            self::fail('Só quem pediu pode descarregar.');
        } catch (NaoEncontrado) {
        }

        self::assertSame(0, $s->apagarAntigas());
        $this->db->executar('UPDATE exportacoes SET criado_em = NOW() - INTERVAL 8 DAY');
        self::assertSame(1, $s->apagarAntigas());
        self::assertFileDoesNotExist($ficheiro);
    }

    public function testExportacaoUsaAsPermissoesDoMomento(): void
    {
        $gestor = $this->funcionario('Gestor de estabelecimento', 'g@siga.test');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $gestor, 'posto_id' => $this->posto]);
        $this->db->inserir('exportacoes', ['funcionario_id' => $gestor, 'tipo' => 'atendimentos', 'formato' => 'csv', 'filtros' => json_encode(['de' => self::DIA, 'ate' => self::DIA, 'posto_id' => (string) $this->posto])]);
        $this->db->executar('DELETE FROM funcionario_postos WHERE funcionario_id = ?', [$gestor]);
        self::assertSame(0, $this->exportacoes(3)->gerarPendentes());
        self::assertSame('FALHOU', $this->db->valor('SELECT estado FROM exportacoes'));
    }

    public function testAgendaDoDiaVaiEmPdfParaOGestor(): void
    {
        $gestor = $this->funcionario('Gestor de estabelecimento', 'g@siga.test');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $gestor, 'posto_id' => $this->posto]);
        $s = App::contentor()->get(AgendaDiariaService::class);
        $this->db->executar("UPDATE marcacoes SET estado = 'CANCELADA'");
        self::assertSame(0, $s->enviar(), 'sem marcações não há email');
        $this->marcada('08:00', 'CONFIRMADA', date('Y-m-d'));
        self::assertSame(1, $s->enviar());
        $s->enviar();
        $n = $this->db->linhas("SELECT * FROM notificacoes WHERE modelo_chave = 'agenda_do_dia'");
        self::assertCount(1, $n);
        $anexos = App::contentor()->get(\App\Modules\Notificacoes\Services\ConteudoMarcacao::class)->anexos('agenda_do_dia', 'EMAIL', null, $n[0]['chave_unica']);
        self::assertSame('siga-agenda-' . date('Y-m-d') . '.pdf', array_key_first($anexos));
        self::assertStringStartsWith('%PDF', reset($anexos)[1]);
    }

    /** O dia do teste CA-11. Os comentários com as contas estão em cima. */
    private function diaDeTeste(): void
    {
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => self::DIA, 'hora_inicio' => '07:00', 'hora_fim' => '07:15', 'capacidade' => 2]);
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => self::DIA, 'hora_inicio' => '07:15', 'hora_fim' => '07:30', 'capacidade' => 5, 'bloqueada' => 1]);
        $a = $this->marcada('08:00', 'CONCLUIDA');
        $this->senha('MARCACAO', 'CONCLUIDA', $a, '08:00', '08:05', '08:05', '08:20');
        $b = $this->marcada('08:15', 'INCOMPLETA');
        $this->senha('MARCACAO', 'INCOMPLETA', $b, '08:15', '08:30', '08:31', '08:41');
        $primeira = $this->senha('MARCACAO', 'TRANSFERIDA', null, '08:30', '08:32', '08:32', '08:35');
        $this->senha('MARCACAO', 'CONCLUIDA', $this->marcada('08:30', 'CONCLUIDA'), '08:35', '09:00', '09:00', '09:20', self::DIA, $primeira);
        $this->marcada('08:40', 'FALTOU');
        $this->senha('MARCACAO', 'AUSENTE', $this->marcada('08:45', 'AUSENTE'), '08:45', '08:50', null, null);
        $this->marcada('08:50', 'CANCELADA');
        $this->marcada('08:55', 'CONFIRMADA');
        $this->marcada('08:58', 'EXPIRADA');
        $this->senha('WALKIN', 'CONCLUIDA', null, '08:10', '09:10', '09:10', '09:15');
        $this->senha('MARCACAO', 'CANCELADA', null, '10:00', null, null, null);
        foreach ([$a => 5, $b => 2] as $m => $nota) {
            $this->db->inserir('avaliacoes', ['marcacao_id' => $m, 'nota' => $nota]);
        }
        foreach (['SEM_VAGAS' => 3, 'SEM_QUOTA' => 1] as $motivo => $total) {
            $this->db->inserir('procura_nao_satisfeita', ['data' => self::DIA, 'posto_id' => $this->posto, 'servico_id' => $this->servico, 'motivo' => $motivo, 'total' => $total]);
        }
        foreach ([['08:00', '09:00', 'FECHADO'], ['09:00', '09:15', 'EM_PAUSA'], ['09:15', '09:45', 'FECHADO']] as [$de, $ate, $estado]) {
            $this->db->inserir('sessoes_balcao', ['funcionario_id' => $this->atendente, 'balcao_id' => $this->balcoes[0], 'inicio' => self::DIA . " {$de}", 'fim' => self::DIA . " {$ate}", 'estado' => $estado]);
        }
    }

    private function marcada(string $hora, string $estado, string $dia = self::DIA): int
    {
        $vaga = $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => $dia, 'hora_inicio' => $hora, 'hora_fim' => '23:00', 'capacidade' => 1]);

        return $this->db->inserir('marcacoes', ['codigo' => 'M-' . ++$this->sequencia, 'utente_id' => $this->utente, 'posto_id' => $this->posto, 'servico_id' => $this->servico, 'vaga_id' => $vaga, 'data' => $dia, 'hora' => $hora,
            'ano_semana' => SemanaIso::chave(new DateTimeImmutable($dia)), 'estado' => $estado, 'nome_snapshot' => 'Rosa Teste', 'documento_snapshot' => '009999991LA041',
            'criado_em' => (new DateTimeImmutable("{$dia} 22:00"))->modify('-4 days')->format('Y-m-d H:i:s')]);
    }

    private function senha(string $tipo, string $estado, ?int $marcacao, string $ordem, ?string $chamada, ?string $inicio, ?string $fim, string $dia = self::DIA, ?int $de = null): int
    {
        $n = ++$this->sequencia;
        $em = static fn (?string $hora): ?string => $hora === null ? null : "{$dia} {$hora}:00";

        return $this->db->inserir('senhas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => $dia, 'numero' => "Z{$n}", 'token' => bin2hex(random_bytes(16)), 'sequencia' => $n, 'tipo' => $tipo, 'estado' => $estado,
            'marcacao_id' => $marcacao, 'funcionario_id' => $chamada === null ? null : $this->atendente, 'emitida_em' => $em($ordem), 'ordem_em' => $em($ordem), 'chamada_em' => $em($chamada),
            'inicio_atendimento_em' => $em($inicio), 'fim_atendimento_em' => $em($fim), 'transferida_de' => $de]);
    }

    private function funcionario(string $perfil, string $email): int
    {
        return $this->db->inserir('funcionarios', ['nome' => $perfil, 'email' => $email, 'senha_hash' => 'x', 'perfil_id' => $this->db->valor('SELECT id FROM perfis WHERE nome = ?', [$perfil])]);
    }

    private function agregar(string $de = self::DIA, string $ate = self::DIA): void
    {
        App::contentor()->get(AgregadorService::class)->intervalo($de, $ate);
    }

    private function filtro(string $de = self::DIA, string $ate = self::DIA): Filtro
    {
        return Filtro::ler(['de' => $de, 'ate' => $ate, 'posto_id' => (string) $this->posto], $this->global);
    }

    /** @return array<string, float|null> */
    private function kpi(): array
    {
        return array_map(static fn (array $k): ?float => $k['valor'], $this->metricas()->resumo($this->filtro()));
    }

    private function metricas(): MetricasService
    {
        return App::contentor()->get(MetricasService::class);
    }

    private function exportacoes(int $limite): ExportacaoService
    {
        $c = App::contentor();

        return new ExportacaoService($c->get(Database::class), $c->get(Config::class), $c->get(RelatorioService::class), $c->get(FuncionarioRepository::class), $c->get(NotificacaoService::class),
            $c->get(AuditoriaService::class), $c->get(LoggerInterface::class), $limite);
    }

    /** @param array<string, string> $dados */
    private function exportar(string $tipo, string $formato, array $dados): string
    {
        $quem = ['id' => $this->atendente, 'ambito' => 'GLOBAL', 'permissoes' => ['agenda.ver', 'funcionarios.gerir', 'utentes.ver']];

        return (string) ($this->exportacoes(50_000)->pedir($tipo, $formato, $dados, $quem)['conteudo'] ?? '');
    }

    /** @param array<string, string> $dados @return list<list<string>> linhas da primeira folha */
    private function xlsx(string $tipo, array $dados): array
    {
        $caminho = (string) tempnam(sys_get_temp_dir(), 'siga');
        file_put_contents($caminho, $this->exportar($tipo, 'xlsx', $dados));
        $zip = new ZipArchive();
        self::assertTrue($zip->open($caminho));
        $folha = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($caminho);
        $linhas = [];
        foreach ($folha->sheetData->row as $linha) {
            $valores = [];
            foreach ($linha->c as $c) {
                $coluna = preg_replace('/\d/', '', (string) $c['r']);
                $indice = count($valores);
                if ($coluna !== '') {
                    $indice = array_reduce(str_split($coluna), static fn (int $n, string $l): int => $n * 26 + ord($l) - 64, 0) - 1;
                }
                $valores = array_pad($valores, $indice, '');
                $valores[$indice] = (string) ($c->is->t ?? $c->v);
            }
            $linhas[] = $valores;
        }

        return $linhas;
    }
}
