<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Admin\Services\SuspensaoService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Marcacao\Services\FaltaService;
use App\Modules\Marcacao\Services\LembreteService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Modules\Notificacoes\Services\ConteudoMarcacao;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Modules\Sistema\Services\Agendador;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use DateTimeImmutable;

/** Lembretes, faltas, suspensões, agendador e bloqueios com marcações (RN-06, RN-22, RF-57). */
final class AvisosEFaltasTest extends CasoComBase
{
    use ConfiguraPosto;

    private int $utente;
    private Ambito $global;
    private int $autor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $this->utente = $this->criarUtente(1);
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->autor = $this->db->inserir('funcionarios', ['nome' => 'Autor', 'email' => 'autor@siga.test', 'senha_hash' => 'x',
            'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Administrador'")]);
    }

    public function testLembreteUmaVezPorDataMarcada(): void
    {
        $id = $this->marcar($this->utente, self::dia(5), '08:00');
        self::assertSame(0, $this->lembretes()->enfileirar());

        $this->mudarHora($id, '+20 hours');
        self::assertSame(1, $this->lembretes()->enfileirar());
        self::assertSame(0, $this->lembretes()->enfileirar());
        self::assertSame(2, $this->contar('marcacao_lembrete'));

        // Mudou de hora: recebe outro. O que ficou por enviar já não vale.
        $this->mudarHora($id, '+22 hours');
        self::assertSame(1, $this->lembretes()->enfileirar());
        self::assertSame(4, $this->contar('marcacao_lembrete'));
        App::contentor()->get(NotificacaoService::class)->enviarPendentes();
        self::assertSame(2, $this->contar('marcacao_lembrete'));

        $this->db->executar('UPDATE notificacoes SET estado = \'PENDENTE\', proxima_tentativa_em = NULL');
        $this->db->executar("UPDATE marcacoes SET estado = 'CANCELADA' WHERE id = ?", [$id]);
        App::contentor()->get(NotificacaoService::class)->enviarPendentes();
        self::assertSame(0, $this->contar('marcacao_lembrete'));
        self::assertSame(0, $this->lembretes()->enfileirar());
    }

    public function testOLembreteUsaAHoraDoPosto(): void
    {
        $id = $this->marcar($this->utente, self::dia(5), '08:00');
        // São 24 h e meia à hora de Luanda (UTC+1), mas 23 h e meia para um posto em UTC+2.
        $this->mudarHora($id, '+24 hours 30 minutes');
        self::assertSame(0, $this->lembretes()->enfileirar());
        $this->db->executar("UPDATE postos SET fuso_horario = 'Africa/Maputo' WHERE id = ?", [$this->posto]);
        self::assertSame(1, $this->lembretes()->enfileirar());
    }

    public function testAnexosSoEnquantoEstiverConfirmada(): void
    {
        $id = $this->marcar($this->utente, self::dia(5), '08:00');
        $conteudo = App::contentor()->get(ConteudoMarcacao::class);
        $anexos = array_values($conteudo->anexos('marcacao_confirmada', 'EMAIL', $id));
        self::assertSame(['application/pdf', 'text/calendar'], array_column($anexos, 0));
        self::assertStringStartsWith('%PDF-', $anexos[0][1]);
        self::assertSame([], $conteudo->anexos('marcacao_confirmada', 'SMS', $id));
        self::assertSame([], $conteudo->anexos('marcacao_lembrete', 'EMAIL', $id));
        $this->db->executar("UPDATE marcacoes SET estado = 'CANCELADA' WHERE id = ?", [$id]);
        self::assertSame([], $conteudo->anexos('marcacao_confirmada', 'EMAIL', $id));
    }

    public function testRn06ToleranciaETresFaltasSuspendem(): void
    {
        $ids = [];
        foreach ([5, 12, 19] as $n => $dia) {
            $ids[] = $id = $this->marcar($this->utente, self::dia($dia), '08:00');
            $this->mudarHora($id, $n === 2 ? '-10 minutes' : '-' . (10 * ($n + 1)) . ' days');
        }
        // A terceira ainda está dentro dos 15 minutos.
        self::assertSame(['faltas' => 2, 'suspensas' => 0], $this->faltas());
        self::assertSame(['faltas' => 0, 'suspensas' => 0], $this->faltas());
        self::assertSame(2, $this->contar('marcacao_falta'));

        // Com uma tolerância própria do posto, já não está.
        $this->db->inserir('parametros', ['chave' => 'tolerancia_atraso_min', 'posto_id' => $this->posto, 'valor' => '5']);
        self::assertSame(['faltas' => 1, 'suspensas' => 1], $this->faltas());
        self::assertSame(2, $this->contar('conta_suspensa'));
        self::assertSame('SISTEMA', $this->db->valor("SELECT actor_tipo FROM marcacao_historico WHERE marcacao_id = ? AND estado_para = 'FALTOU'", [$ids[0]]));
        $ate = (string) $this->db->valor('SELECT suspenso_ate FROM utentes WHERE id = ?', [$this->utente]);
        self::assertSame(self::dia(30), substr($ate, 0, 10));
        $this->recusa('CONTA_SUSPENSA', fn () => $this->reservar(26));

        // O gestor levanta e volta a poder marcar. As faltas antigas já não contam: a próxima é a primeira.
        $this->levantar($this->utente);
        self::assertGreaterThan(0, $this->reservar(26));
        $nova = $this->marcar($this->utente, self::dia(20), '09:00');
        $this->db->executar('UPDATE utentes SET faltas_desde = NOW() - INTERVAL 1 DAY WHERE id = ?', [$this->utente]);
        $this->db->executar("UPDATE marcacoes SET data = data - INTERVAL 5 DAY WHERE estado = 'FALTOU'");
        $this->mudarHora($nova, '-1 hour');
        self::assertSame(['faltas' => 1, 'suspensas' => 0], $this->faltas());
    }

    public function testFaltasAntigasNaoContam(): void
    {
        foreach ([5, 12, 19] as $n => $dia) {
            $this->mudarHora($this->marcar($this->utente, self::dia($dia), '08:00'), '-' . (60 * $n + 1) . ' days');
        }
        self::assertSame(['faltas' => 3, 'suspensas' => 0], $this->faltas());
    }

    public function testLevantarSuspensaoSoNoAmbitoDoGestor(): void
    {
        $this->db->executar('UPDATE utentes SET suspenso_ate = NOW() + INTERVAL 5 DAY WHERE id = ?', [$this->utente]);
        $this->marcar($this->utente, self::dia(5), '08:00');
        $daqui = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto]]);
        $doOutro = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto + 1000]]);
        $servico = App::contentor()->get(SuspensaoService::class);
        self::assertCount(1, $servico->listar($daqui));
        self::assertCount(0, $servico->listar($doOutro));
        try {
            $servico->levantar($this->utente, ['motivo' => ''], $daqui);
            self::fail('O motivo é obrigatório.');
        } catch (ErroValidacao) {
            self::assertCount(1, $servico->listar($this->global));
        }
        $servico->levantar($this->utente, ['motivo' => 'Engano'], $daqui);
        self::assertStringContainsString('Engano', (string) $this->db->valor("SELECT dados_depois FROM auditoria WHERE accao = 'utente.suspensao_levantada'"));
        $this->expectException(NaoEncontrado::class);
        $servico->levantar($this->utente, ['motivo' => 'Outra vez'], $daqui);
    }

    public function testAgendadorCorreCadaTarefaUmaVezPorPeriodo(): void
    {
        $agendador = App::contentor()->get(Agendador::class);
        $as = static fn (string $hora): array => array_keys($agendador->correr(new DateTimeImmutable("2030-01-01 {$hora}")));
        $todas = ['reservas:expirar', 'vagas:gerar', 'lembretes:enviar', 'faltas:marcar', 'fila:fechar', 'metricas:fechar', 'metricas:agregar', 'avaliacoes:pedir', 'agenda:enviar', 'dados:reter',
            'contas:limpar', 'notificacoes:enviar', 'exportacoes:gerar'];
        $as('00:00');
        $agendador->correr(new DateTimeImmutable('2030-01-01 23:59'));
        $as = static fn (string $hora): array => array_keys($agendador->correr(new DateTimeImmutable("2030-01-02 {$hora}")));
        // A agenda do dia só sai às 06:00.
        self::assertSame(array_values(array_diff($todas, ['agenda:enviar'])), $as('00:01'));
        self::assertSame([], $as('00:01'));
        self::assertSame(['reservas:expirar', 'notificacoes:enviar', 'exportacoes:gerar'], $as('00:02'));
        self::assertSame(['reservas:expirar', 'faltas:marcar', 'notificacoes:enviar', 'exportacoes:gerar'], $as('00:05'));
        self::assertSame(['reservas:expirar', 'lembretes:enviar', 'faltas:marcar', 'metricas:agregar', 'avaliacoes:pedir', 'notificacoes:enviar', 'exportacoes:gerar'], $as('00:15'));
        self::assertNotContains('agenda:enviar', $as('05:59'));
        self::assertContains('agenda:enviar', $as('06:00'));
        // Falhou a meia-noite: as diárias correm na mesma.
        self::assertSame($todas, array_keys($agendador->correr(new DateTimeImmutable('2030-01-03 07:33'))));
    }

    public function testT16BloqueioCancelaLibertaASemanaEAvisa(): void
    {
        $dia = self::dia(5);
        $id = $this->marcar($this->utente, $dia, '08:00');
        $this->db->executar('UPDATE marcacoes SET ordem_semanal = 1 WHERE id = ?', [$id]);
        $this->recusa('TEM_MARCACOES', fn () => $this->desfazer(fn () => $this->bloquear("{$dia}T07:00", "{$dia}T11:00")));
        self::assertSame('CONFIRMADA', $this->linha($id)['estado']);

        $feito = $this->bloquear("{$dia}T07:00", "{$dia}T11:00", 'CANCELAR');
        self::assertSame([1, 0], [$feito['canceladas'], $feito['movidas']]);
        $m = $this->linha($id);
        self::assertSame(['CANCELADA', 'POSTO', null], [$m['estado'], $m['cancelada_por'], $m['ordem_semanal']]);
        self::assertSame(2, $this->contar('marcacao_cancelada_posto'));
        self::assertStringContainsString("/marcar?posto={$this->posto}&servico={$this->servico}", (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE canal = 'EMAIL'"));
        self::assertSame(0, (int) $this->db->valor('SELECT SUM(ocupadas) FROM vagas WHERE posto_id = ?', [$this->posto]));

        // Pode marcar de novo, mesmo noutro dia da mesma semana, e não ficou com faltas.
        $mesmaSemana = (int) (new DateTimeImmutable($dia))->format('N') === 7 ? 4 : 6;
        self::assertGreaterThan(0, $this->reservar($mesmaSemana));
        self::assertSame(['faltas' => 0, 'suspensas' => 0], $this->faltas());
    }

    public function testImpactoMostraODestinoENaoGravaNada(): void
    {
        $dia = self::dia(5);
        $id = $this->marcar($this->utente, $dia, '08:00');
        $this->marcar($this->criarUtente(2), $dia, '09:45', 'RESERVADA');
        $antes = $this->db->linhas('SELECT * FROM vagas WHERE posto_id = ? ORDER BY id', [$this->posto]);
        $afectadas = $this->bloqueios()->impacto($this->dados("{$dia}T07:00", "{$dia}T09:00"), $this->global, $this->autor);
        self::assertSame([$id], array_column($afectadas, 'id'));
        self::assertSame(['data' => $dia, 'hora' => '09:00'], $afectadas[0]['destino']);
        self::assertSame($antes, $this->db->linhas('SELECT * FROM vagas WHERE posto_id = ? ORDER BY id', [$this->posto]));
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM bloqueios'));
        self::assertSame(0, $this->contar('marcacao_movida_posto'));

        $feito = $this->bloquear("{$dia}T07:00", "{$dia}T09:00", 'MOVER');
        self::assertSame([0, 1], [$feito['canceladas'], $feito['movidas']]);
        $m = $this->linha($id);
        self::assertSame(['CONFIRMADA', $dia, '09:00:00', 0], [$m['estado'], $m['data'], $m['hora'], (int) $m['reagendamentos']]);
        self::assertSame(2, $this->contar('marcacao_movida_posto'));
        self::assertStringContainsString('às 08:00', (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE canal = 'EMAIL'"));
    }

    public function testSoPerdemOLugarAsUltimasQueNaoCabem(): void
    {
        $dia = self::dia(5);
        $primeira = $this->marcar($this->utente, $dia, '08:00');
        $segunda = $this->marcar($this->criarUtente(2), $dia, '08:00');
        $feito = $this->bloqueios()->criar($this->dados("{$dia}T07:00", "{$dia}T11:00") + ['balcao_id' => (string) $this->balcoes[0], 'accao_marcacoes' => 'CANCELAR'], $this->global, $this->autor);
        self::assertSame(1, $feito['canceladas']);
        self::assertSame(['CONFIRMADA', 'CANCELADA'], [$this->linha($primeira)['estado'], $this->linha($segunda)['estado']]);
        self::assertSame(['capacidade' => 1, 'ocupadas' => 1], $this->db->linha('SELECT capacidade, ocupadas FROM vagas WHERE id = ?', [$this->linha($primeira)['vaga_id']]));
    }

    public function testMoverRespeitaOLimiteSemanalECancelaSeNaoHouverVaga(): void
    {
        $dia = self::dia(5);
        $id = $this->marcar($this->utente, $dia, '08:00');
        // Todas as vagas livres são bloqueadas, menos as de uma semana em que já tem outra marcação.
        $outra = self::dia(19);
        $this->marcar($this->utente, $outra, '08:00');
        $this->db->executar('UPDATE vagas SET bloqueada = 1 WHERE posto_id = ? AND data NOT IN (?, ?)', [$this->posto, $dia, $outra]);
        $feito = $this->bloquear("{$dia}T00:00", "{$dia}T23:00", 'MOVER');
        self::assertSame([1, 0], [$feito['canceladas'], $feito['movidas']]);
        self::assertSame('CANCELADA', $this->linha($id)['estado']);
    }

    public function testUmaMarcacaoADecorrerQuandoOBloqueioComecaTambemEAfectada(): void
    {
        $dia = self::dia(5);
        $this->marcar($this->utente, $dia, '08:00');
        self::assertSame(1, $this->bloquear("{$dia}T08:10", "{$dia}T09:00", 'CANCELAR')['canceladas']);
    }

    private function lembretes(): LembreteService
    {
        return App::contentor()->get(LembreteService::class);
    }

    /** @return array{faltas: int, suspensas: int} */
    private function faltas(): array
    {
        return App::contentor()->get(FaltaService::class)->marcar();
    }

    private function bloqueios(): BloqueioService
    {
        return App::contentor()->get(BloqueioService::class);
    }

    private function levantar(int $utente): void
    {
        App::contentor()->get(SuspensaoService::class)->levantar($utente, ['motivo' => 'Falou com o posto'], $this->global);
    }

    private function reservar(int $dia): int
    {
        $vaga = (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND data = ? ORDER BY hora_inicio LIMIT 1', [$this->posto, self::dia($dia)]);

        return App::contentor()->get(MarcacaoService::class)->reservar($this->utente, $vaga);
    }

    /** Muda só a data e a hora da marcação, para a pôr no passado ou perto de agora. */
    private function mudarHora(int $id, string $quando): void
    {
        $em = new DateTimeImmutable($quando);
        $this->db->executar('UPDATE marcacoes SET data = ?, hora = ? WHERE id = ?', [$em->format('Y-m-d'), $em->format('H:i:s'), $id]);
    }

    private function contar(string $modelo): int
    {
        return (int) $this->db->valor('SELECT COUNT(*) FROM notificacoes WHERE modelo_chave = ?', [$modelo]);
    }

    /** @return array<string, mixed> */
    private function linha(int $id): array
    {
        return $this->db->linha('SELECT * FROM marcacoes WHERE id = ?', [$id]) ?? [];
    }

    /** @return array<string, string> */
    private function dados(string $inicio, string $fim): array
    {
        return ['posto_id' => (string) $this->posto, 'inicio' => $inicio, 'fim' => $fim, 'motivo' => 'Obras'];
    }

    /** @return array{id: int, canceladas: int, movidas: int} */
    private function bloquear(string $inicio, string $fim, ?string $accao = null): array
    {
        return $this->bloqueios()->criar($this->dados($inicio, $fim) + ['accao_marcacoes' => $accao], $this->global, $this->autor);
    }

    /** Dentro da transacção do teste, uma recusa não desfaz o que já foi feito. @param callable(): mixed $accao */
    private function desfazer(callable $accao): mixed
    {
        return $this->db->simular($accao);
    }

    /** @param callable(): mixed $accao */
    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $accao();
            self::fail("Devia dar {$codigo}.");
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);
        }
    }

    private function criarUtente(int $n): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => "99999999{$n}LA04{$n}",
            'data_nascimento' => '1990-01-01', 'email' => "u{$n}@siga.test", 'telemovel' => "92399999{$n}", 'senha_hash' => 'x',
            'aceitou_termos_em' => '2026-01-01 00:00:00', 'email_verificado_em' => '2026-01-01 00:00:00']);
    }
}
