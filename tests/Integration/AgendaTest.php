<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Contexto;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auditoria\Services\ConsultaAuditoria;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Marcacao\Services\AgendaService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Agenda do posto (RF-61) e consulta da auditoria (RF-67). */
final class AgendaTest extends CasoComBase
{
    use ConfiguraPosto;

    private const RECEPCAO = ['id' => 0, 'ambito' => 'POSTO', 'permissoes' => ['agenda.ver', 'fila.checkin', 'marcacoes.cancelar', 'utentes.ver']];
    private int $rosa;
    private int $bento;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $this->rosa = $this->utente('Rosa Múcua', 1);
        $this->bento = $this->utente('Bento Kiala', 2);
    }

    protected function tearDown(): void
    {
        App::contentor()->get(Contexto::class)->actorTipo = 'SISTEMA';
        App::contentor()->get(Contexto::class)->actorId = null;
        parent::tearDown();
    }

    public function testDiaComFiltrosEResumo(): void
    {
        $b = $this->marcar($this->bento, self::dia(3), '09:00');
        $a = $this->marcar($this->rosa, self::dia(3), '08:15');
        $c = $this->marcar($this->rosa, self::dia(3), '09:30', 'CANCELADA');
        $this->marcar($this->rosa, self::dia(3), '09:45', 'EXPIRADA');
        $this->marcar($this->bento, self::dia(4), '09:00');

        self::assertSame([$a, $b, $c], $this->ids(['data' => self::dia(3)]));
        self::assertSame([$c], $this->ids(['data' => self::dia(3), 'estado' => 'CANCELADA']));
        self::assertSame([$a, $b, $c], $this->ids(['data' => self::dia(3), 'estado' => 'RESERVADA']), 'um estado que não se mostra é ignorado');
        self::assertSame([], $this->ids(['data' => self::dia(3), 'servico_id' => (string) ($this->servico + 999)]));
        self::assertSame(['CONFIRMADA' => 2, 'CANCELADA' => 1], $this->agenda()->resumo($this->filtros(['data' => self::dia(3)]), $this->recepcao()));

        $porDia = $this->agenda()->porDia($this->filtros(['data' => self::dia(3)]), $this->recepcao());
        self::assertCount(7, $porDia);
        self::assertSame(2, $porDia[self::dia(3)], 'as canceladas não contam');
    }

    public function testPesquisaEmTodosOsDiasPrimeiroAsProximas(): void
    {
        $longe = $this->marcar($this->rosa, self::dia(9), '08:00');
        $perto = $this->marcar($this->rosa, self::dia(2), '08:00');
        $this->marcar($this->bento, self::dia(2), '08:15');
        foreach ([$longe, $perto] as $id) {
            $this->db->actualizar('marcacoes', $id, ['nome_snapshot' => 'Rosa Múcua', 'documento_snapshot' => '009999991LA041']);
        }
        $antiga = $this->passada($this->rosa, 5);
        foreach (['rosa', 'mucua', '009999991 LA041'] as $q) {
            self::assertSame([$perto, $longe, $antiga], $this->ids(['q' => $q]), $q);
        }
        $codigo = $this->db->valor('SELECT codigo FROM marcacoes WHERE id = ?', [$longe]);
        self::assertSame([$longe], $this->ids(['q' => strtolower($codigo)]));
        self::assertSame([], $this->ids(['q' => '%%%']));
    }

    public function testSoMostraOsPostosEOsServicosDeCadaUm(): void
    {
        $id = $this->marcar($this->rosa, self::dia(3), '08:00');
        $fora = ['postos' => [$this->posto + 1000]] + self::RECEPCAO;
        $this->naoEncontra(fn () => $this->agenda()->filtros(['posto_id' => (string) $this->posto], $fora));
        $this->naoEncontra(fn () => $this->agenda()->obter($id, $fora));
        $this->naoEncontra(fn () => $this->agenda()->filtros([], $this->recepcao()));

        $outro = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]), 'codigo' => 'SRV-U', 'letra_senha' => 'Y', 'nome' => 'Outro', 'duracao_min' => 15]);
        $this->db->executar('UPDATE balcao_servicos SET servico_id = ? WHERE balcao_id = ?', [$outro, $this->balcoes[1]]);
        $f = $this->db->inserir('funcionarios', ['nome' => 'A', 'email' => 'a@siga.test', 'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Atendente'"), 'senha_hash' => 'x']);
        $atendente = ['id' => $f, 'ambito' => 'POSTO', 'postos' => [$this->posto], 'permissoes' => ['agenda.ver', 'fila.ver', 'fila.atender']];
        self::assertNull($this->agenda()->servicos($atendente), 'sem balcões atribuídos, vê tudo');
        self::assertNull($this->agenda()->detalhe($id, $atendente)['utente'], 'sem permissão para ver utentes, não vê contactos');
        $this->db->inserir('funcionario_balcoes', ['funcionario_id' => $f, 'balcao_id' => $this->balcoes[1]]);
        $filtros = $this->agenda()->filtros(['posto_id' => (string) $this->posto, 'data' => self::dia(3)], $atendente);
        self::assertSame([[], [], []], [$this->agenda()->dia($filtros, $atendente)->linhas, $this->agenda()->resumo($filtros, $atendente), $this->agenda()->semana($filtros, $atendente)['horas']]);
        $this->naoEncontra(fn () => $this->agenda()->obter($id, $atendente));
        self::assertNull($this->agenda()->servicos(['id' => $f] + self::RECEPCAO), 'a recepção vê sempre tudo');
    }

    public function testSemanaSomaALotacaoPorHora(): void
    {
        $segunda = date('Y-m-d', (int) strtotime('monday next week'));
        $domingo = date('Y-m-d', (int) strtotime("{$segunda} +6 days"));
        $this->marcar($this->rosa, $segunda, '08:15');
        $this->marcar($this->bento, $segunda, '08:30');
        $this->db->executar("UPDATE vagas SET bloqueada = 1 WHERE posto_id = ? AND data = ? AND hora_inicio >= '09:00'", [$this->posto, $domingo]);
        $s = $this->agenda()->semana($this->filtros(['data' => $domingo]), $this->recepcao());
        self::assertSame([$segunda, $domingo], [$s['dias'][0], $s['dias'][6]], 'o domingo é o último dia da semana');
        self::assertSame(['ocupadas' => 2, 'lugares' => 8], $s['horas'][8][$segunda]);
        self::assertSame(['ocupadas' => 0, 'lugares' => 8], $s['horas'][9][$segunda]);
        self::assertArrayNotHasKey($domingo, $s['horas'][9]);
    }

    public function testCancelarNoPosto(): void
    {
        $hoje = $this->marcar($this->rosa, self::dia(1), '08:00');
        $this->db->actualizar('marcacoes', $hoje, ['ordem_semanal' => 1]);
        $this->marcacoes()->cancelarNoPosto($hoje, 'UTENTE', 'Telefonou a desistir');
        $m = $this->db->linha('SELECT estado, cancelada_por, motivo_cancelamento, ordem_semanal, vaga_id FROM marcacoes WHERE id = ?', [$hoje]);
        self::assertSame(['CANCELADA', 'UTENTE', 'Telefonou a desistir', null], [$m['estado'], $m['cancelada_por'], $m['motivo_cancelamento'], $m['ordem_semanal']]);
        self::assertSame(0, (int) $this->db->valor('SELECT ocupadas FROM vagas WHERE id = ?', [$m['vaga_id']]));
        self::assertSame(['marcacao_cancelada_utente:EMAIL'], $this->avisos());

        $this->marcacoes()->cancelarNoPosto($this->marcar($this->bento, self::dia(1), '08:00'), 'POSTO', 'Falta de energia');
        self::assertSame(['marcacao_cancelada_posto:EMAIL', 'marcacao_cancelada_posto:SMS'], array_slice($this->avisos(), 1));
        $this->recusa('ESTADO_INVALIDO', fn () => $this->marcacoes()->cancelarNoPosto($hoje, 'POSTO', 'Outra vez'));
        $this->naoEncontra(fn () => $this->marcacoes()->cancelarNoPosto(999999, 'POSTO', 'x'));
    }

    public function testReagendarNoPostoNaoOlhaAoPrazoMasRespeitaOLimiteSemanal(): void
    {
        $id = $this->marcar($this->rosa, self::dia(0), '08:00'); // já fora do prazo do utente
        $this->db->actualizar('marcacoes', $id, ['reagendamentos' => 2]);
        $this->db->actualizar('utentes', $this->rosa, ['suspenso_ate' => date('Y-m-d H:i:s', time() + 86400)]);
        $segunda = date('Y-m-d', (int) strtotime('monday next week +7 days'));
        $this->marcacoes()->reagendarNoPosto($this->rosa, $id, $this->vaga($segunda, '09:00'));
        $m = $this->db->linha('SELECT data, hora, reagendamentos, estado FROM marcacoes WHERE id = ?', [$id]);
        self::assertSame([$segunda, '09:00:00', 2, 'CONFIRMADA'], [$m['data'], $m['hora'], (int) $m['reagendamentos'], $m['estado']]);
        self::assertSame(0, (int) $this->db->valor('SELECT ocupadas FROM vagas WHERE id = ?', [$this->vaga(self::dia(0), '08:00')]));
        self::assertSame(['marcacao_reagendada:EMAIL', 'marcacao_reagendada:SMS'], $this->avisos());

        $outra = $this->marcar($this->rosa, date('Y-m-d', (int) strtotime("{$segunda} -7 days")), '08:00');
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcacoes()->reagendarNoPosto($this->rosa, $outra, $this->vaga(date('Y-m-d', (int) strtotime("{$segunda} +1 day")), '08:00')));
        $this->recusa('FORA_DA_JANELA', fn () => $this->marcacoes()->reagendarNoPosto($this->rosa, $outra, $this->vaga(self::dia(0), '08:15')));
    }

    public function testDetalheDizQuemFezCadaCoisaEFicaNaAuditoria(): void
    {
        $f = $this->db->inserir('funcionarios', ['nome' => 'Marta Recepção', 'email' => 'm@siga.test', 'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Recepcionista'"), 'senha_hash' => 'x']);
        App::contentor()->get(Contexto::class)->actor('FUNCIONARIO', $f);
        $id = $this->marcar($this->rosa, self::dia(2), '08:00');
        $this->marcacoes()->cancelarNoPosto($id, 'UTENTE', 'Desistiu');
        $m = $this->agenda()->detalhe($id, $this->recepcao());
        self::assertSame(['Marta Recepção', 'CANCELADA'], [$m['historico'][0]['funcionario'], $m['historico'][0]['estado_para']]);
        self::assertSame('rosa1@siga.test', $m['utente']['email']);

        $consulta = App::contentor()->get(ConsultaAuditoria::class);
        $ver = static fn (array $f): array => array_column($consulta->listar(ConsultaAuditoria::filtros($f))->linhas, 'accao');
        self::assertSame(['marcacao.vista', 'marcacao.cancelada'], $ver(['actor' => 'marta']));
        self::assertSame(['marcacao.cancelada'], $ver(['accao' => 'marcacao.cancelada', 'entidade' => 'marcacoes', 'entidade_id' => (string) $id, 'actor_tipo' => 'FUNCIONARIO']));
        self::assertSame([], $ver(['actor' => 'marta', 'actor_tipo' => 'UTENTE']));
        self::assertSame([], $ver(['ate' => self::dia(-1)]));
    }

    public function testExportarAAuditoria(): void
    {
        $registo = App::contentor()->get(AuditoriaService::class);
        for ($i = 0; $i < 1005; $i++) {
            $registo->registar('posto.actualizado', 'postos', $this->posto, ['nome' => "=1+{$i}"], ['nome' => 'Çã; "x"']);
        }
        $consulta = App::contentor()->get(ConsultaAuditoria::class);
        $csv = $consulta->exportar(ConsultaAuditoria::filtros(['entidade' => 'postos', 'entidade_id' => (string) $this->posto]));
        $linhas = explode("\r\n", trim($csv));
        self::assertCount(1006, $linhas);
        $primeira = str_getcsv($linhas[1], ';', '"', '');
        self::assertSame(['Sistema', '', 'Dados do estabelecimento alterados', 'Estabelecimento', (string) $this->posto], array_slice($primeira, 1, 5));
        self::assertSame(['nome' => 'Çã; "x"'], json_decode($primeira[7], true));
        $ultimo = $this->db->linha('SELECT accao, dados_depois FROM auditoria ORDER BY id DESC LIMIT 1');
        self::assertSame('auditoria.exportada', $ultimo['accao']);
        self::assertSame('postos', json_decode($ultimo['dados_depois'], true)['entidade']);

        foreach ([['de' => 'x'], ['de' => '2026-02-01', 'ate' => '2026-01-01']] as $mau) {
            try {
                ConsultaAuditoria::filtros($mau);
                self::fail('Datas inválidas.');
            } catch (ErroValidacao) {
            }
        }
        self::assertSame('', ConsultaAuditoria::filtros(['accao' => "x' OR 1=1", 'entidade' => ['a']])['accao']);
    }

    /** @param array<string, string> $dados @return array<string, mixed> */
    private function filtros(array $dados): array
    {
        return $this->agenda()->filtros($dados + ['posto_id' => (string) $this->posto], $this->recepcao());
    }

    /** @param array<string, string> $dados @return list<int> */
    private function ids(array $dados): array
    {
        return array_map(intval(...), array_column($this->agenda()->dia($this->filtros($dados), $this->recepcao())->linhas, 'id'));
    }

    /** @return list<string> */
    private function avisos(): array
    {
        return array_map(static fn (array $n): string => "{$n['modelo_chave']}:{$n['canal']}", $this->db->linhas('SELECT modelo_chave, canal FROM notificacoes ORDER BY id'));
    }

    private function vaga(string $data, string $hora): int
    {
        return (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $data, $hora]);
    }

    private function passada(int $utente, int $haDias): int
    {
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => self::dia(-$haDias), 'hora_inicio' => '08:00', 'hora_fim' => '08:15', 'capacidade' => 1]);
        $id = $this->marcar($utente, self::dia(-$haDias), '08:00', 'FALTOU');
        $this->db->actualizar('marcacoes', $id, ['nome_snapshot' => 'Rosa Múcua', 'documento_snapshot' => '009999991LA041']);

        return $id;
    }

    private function utente(string $nome, int $n): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => $nome, 'tipo_documento_id' => 1, 'numero_documento' => "00999999{$n}LA041", 'data_nascimento' => '1990-01-01',
            'email' => strtolower(explode(' ', $nome)[0]) . "{$n}@siga.test", 'telemovel' => "+24492399999{$n}", 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
    }

    /** @return array<string, mixed> */
    private function recepcao(): array
    {
        return ['postos' => [$this->posto]] + self::RECEPCAO;
    }

    private function naoEncontra(callable $accao): void
    {
        try {
            $accao();
            self::fail('Devia dar NaoEncontrado.');
        } catch (NaoEncontrado) {
            $this->addToAssertionCount(1);
        }
    }

    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $accao();
            self::fail("Devia dar {$codigo}.");
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);
        }
    }

    private function agenda(): AgendaService
    {
        return App::contentor()->get(AgendaService::class);
    }

    private function marcacoes(): MarcacaoService
    {
        return App::contentor()->get(MarcacaoService::class);
    }
}
