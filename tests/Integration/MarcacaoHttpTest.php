<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;
use DateTimeImmutable;

final class MarcacaoHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
    }

    public function testDoAssistenteAoComprovativo(): void
    {
        $c = $this->verificado();
        $marcar = "/marcar?posto={$this->posto}&servico={$this->servico}";
        self::assertSame(200, $c->pedir('GET', '/marcar')[0]);
        self::assertStringContainsString('Próxima vaga', $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/marcar?posto={$this->posto}")[0]);
        self::assertStringContainsString('Serviço de teste', $c->corpo);

        [$estado, $r] = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(8)]);
        self::assertSame(201, $estado, $c->corpo);
        $id = $r['data']['marcacao_id'];
        self::assertGreaterThan(590, $r['data']['segundos']);
        self::assertSame(200, $c->pedir('GET', "/marcar?marcacao={$id}")[0]);
        self::assertStringContainsString('data-contador', $c->corpo);
        self::assertSame(1, preg_match('/data-idempotencia="([0-9a-f-]{36})"/', $c->corpo, $chave));
        self::assertSame(302, $c->pedir('GET', "/conta/marcacoes/{$id}")[0]);

        self::assertSame(422, $c->api("marcacoes/{$id}/confirmar", ['leu_documentos' => 'on'])[0]);
        $c->fixos = ["Idempotency-Key: {$chave[1]}"];
        [$estado, $r] = $c->api("marcacoes/{$id}/confirmar");
        self::assertSame([422, true], [$estado, isset($r['erro']['campos']['leu_documentos'])], $c->corpo);
        [$estado, $r] = $c->api("marcacoes/{$id}/confirmar", ['leu_documentos' => 'on', 'observacoes' => '<script>alert(1)</script>']);
        self::assertSame([200, 'CONFIRMADA'], [$estado, $r['data']['estado'] ?? null], $c->corpo);
        self::assertSame(200, $c->api("marcacoes/{$id}/confirmar", ['leu_documentos' => 'on'])[0]);
        $c->fixos = [];

        $codigo = $r['data']['codigo'];
        foreach (["/conta/marcacoes/{$id}?feito=confirmada", '/conta/marcacoes', "{$marcar}", "/marcar?reagendar={$id}"] as $pagina) {
            self::assertSame(200, $c->pedir('GET', $pagina)[0], $pagina);
            self::assertStringNotContainsString('<script>alert', $c->corpo);
        }
        self::assertSame(302, $c->pedir('GET', "/marcar?marcacao={$id}")[0]);
        self::assertSame(200, $c->pedir('GET', "/marcacoes/{$id}/comprovativo.pdf")[0]);
        self::assertSame(['application/pdf', '%PDF-'], [$c->cabecalhos['content-type'], substr($c->corpo, 0, 5)]);
        self::assertStringContainsString("{$codigo}.pdf", $c->cabecalhos['content-disposition']);
        self::assertSame(200, $c->pedir('GET', "/marcacoes/{$id}/calendario.ics")[0]);
        self::assertStringStartsWith('BEGIN:VCALENDAR', $c->corpo);

        $limite = $c->pedir('GET', "/api/v1/marcacoes/verificar-limite?servico_id={$this->servico}&data=" . $this->data(9))[1];
        self::assertSame($codigo, $limite['data']['marcacao']['codigo']);
        self::assertNull($c->pedir('GET', "/api/v1/marcacoes/verificar-limite?servico_id={$this->servico}&data=" . $this->data(1))[1]['data']['marcacao']);

        [$estado, $r] = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(9)]);
        self::assertSame([409, 'LIMITE_SEMANAL_ATINGIDO', $codigo], [$estado, $r['erro']['codigo'], $r['erro']['detalhes']['marcacao_conflito']['codigo']], $c->corpo);

        self::assertSame(200, $c->api("marcacoes/{$id}/reagendar", ['vaga_id' => $this->vaga(10)])[0], $c->corpo);
        self::assertCount(1, $c->pedir('GET', '/api/v1/marcacoes?estado=proximas')[1]['data']);
        self::assertSame(200, $c->api("marcacoes/{$id}/cancelar", ['motivo' => 'x'])[0], $c->corpo);
        self::assertCount(0, $c->pedir('GET', '/api/v1/marcacoes?estado=proximas')[1]['data']);
        self::assertSame('CANCELADA', $c->pedir('GET', '/api/v1/marcacoes?estado=anteriores')[1]['data'][0]['estado']);
        self::assertCount(4, $c->pedir('GET', "/api/v1/marcacoes/{$id}")[1]['data']['historico']);
        self::assertSame(404, $c->pedir('GET', "/marcacoes/{$id}/comprovativo.pdf")[0]);
        self::assertSame(200, $c->pedir('GET', '/conta/marcacoes/anteriores?estado=CANCELADA')[0]);
        self::assertStringContainsString($codigo, $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/conta/marcacoes/{$id}")[0]);
    }

    /** O registo não pede o documento: junta-se uma vez, ao confirmar. */
    public function testAPrimeiraMarcacaoPedeODocumentoUmaSoVez(): void
    {
        $this->utente(1);
        $c = $this->verificado(2);
        $this->db->executar("UPDATE utentes SET tipo_documento_id = NULL, numero_documento = NULL, data_nascimento = NULL WHERE email = 'utente2@siga.test'");
        $id = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(8)])[1]['data']['marcacao_id'];
        self::assertSame(200, $c->pedir('GET', "/marcar?marcacao={$id}")[0]);
        self::assertStringContainsString('name="numero_documento"', $c->corpo);
        self::assertStringNotContainsString('name="data_nascimento"', $c->corpo, 'só nas consultas com idade mínima');

        $c->fixos = ['Idempotency-Key: aaaaaaaa-0000-4000-9000-000000000002'];
        $campos = fn (array $dados): array => array_keys($c->api("marcacoes/{$id}/confirmar", $dados)[1]['erro']['campos'] ?? []);
        self::assertSame(['numero_documento', 'leu_documentos'], $campos(['tipo_documento_id' => '1']));
        $dados = ['leu_documentos' => 'on', 'tipo_documento_id' => '1'];
        self::assertSame(['numero_documento'], $campos(['numero_documento' => '123'] + $dados));
        self::assertSame(['numero_documento'], $campos(['numero_documento' => '000000001LA041'] + $dados), 'já é de outra conta');
        self::assertSame('RESERVADA', $this->db->valor('SELECT estado FROM marcacoes WHERE id = ?', [$id]));
        self::assertSame(200, $c->api("marcacoes/{$id}/confirmar", ['numero_documento' => '000000002 la042'] + $dados)[0], $c->corpo);
        self::assertSame(['000000002LA042', '000000002LA042'], array_values($this->db->linha('SELECT m.documento_snapshot, u.numero_documento FROM marcacoes m JOIN utentes u ON u.id = m.utente_id WHERE m.id = ?', [$id]) ?? []));
        $c->fixos = [];

        $outra = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(1)])[1]['data']['marcacao_id'];
        $c->pedir('GET', "/marcar?marcacao={$outra}");
        self::assertStringNotContainsString('name="numero_documento"', $c->corpo);
    }

    /** O painel do utente muda com o estado da marcação mais próxima. */
    public function testPainelDoUtente(): void
    {
        self::assertSame(302, $this->cliente()->pedir('GET', '/conta')[0]);
        $c = $this->verificado();
        self::assertSame(200, $c->pedir('GET', '/conta')[0], $c->corpo);
        self::assertStringContainsString('A sua primeira marcação começa aqui', $c->corpo);
        self::assertSame(302, $c->pedir('GET', '/entrar')[0]);
        self::assertStringEndsWith('/conta', $c->cabecalhos['location']);

        $id = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(8)])[1]['data']['marcacao_id'];
        $c->pedir('GET', '/conta');
        self::assertStringContainsString("/marcar?marcacao={$id}", $c->corpo);

        $this->db->executar("UPDATE marcacoes SET estado = 'CONFIRMADA', expira_em = NULL WHERE id = ?", [$id]);
        $codigo = (string) $this->db->valor('SELECT codigo FROM marcacoes WHERE id = ?', [$id]);
        $c->pedir('GET', '/conta');
        self::assertStringContainsString($codigo, $c->corpo);
        self::assertStringContainsString("/marcacoes/{$id}/comprovativo.pdf", $c->corpo);
        self::assertMatchesRegularExpression('/Faltam \d+ dias|É amanhã/', $c->corpo);

        // Na fila, mas sem senha encontrada: a página abre na mesma, sem comprovativo.
        $this->db->executar("UPDATE marcacoes SET estado = 'EM_FILA' WHERE id = ?", [$id]);
        self::assertSame(200, $c->pedir('GET', '/conta')[0]);
        self::assertStringNotContainsString('comprovativo.pdf', $c->corpo);

        $outro = $this->verificado(2);
        $outro->pedir('GET', '/conta');
        self::assertStringNotContainsString($codigo, $outro->corpo);
    }

    public function testMarcacaoDeOutroUtenteNaoExiste(): void
    {
        $dono = $this->verificado(1);
        $id = $dono->api('marcacoes/reservar', ['vaga_id' => $this->vaga(8)])[1]['data']['marcacao_id'];
        $outro = $this->verificado(2);
        foreach (["/api/v1/marcacoes/{$id}", "/conta/marcacoes/{$id}", "/marcacoes/{$id}/comprovativo.pdf", "/marcacoes/{$id}/calendario.ics", "/marcar?marcacao={$id}", "/marcar?reagendar={$id}"] as $caminho) {
            self::assertSame(404, $outro->pedir('GET', $caminho)[0], $caminho);
        }
        self::assertSame(404, $outro->api("marcacoes/{$id}/reserva", [], 'DELETE')[0]);
        self::assertSame(404, $outro->api("marcacoes/{$id}/cancelar")[0]);
        self::assertSame(404, $outro->api("marcacoes/{$id}/reagendar", ['vaga_id' => $this->vaga(9)])[0]);
        self::assertSame(200, $dono->api("marcacoes/{$id}/reserva", [], 'DELETE')[0]);
        self::assertSame(401, $this->cliente()->pedir('GET', '/api/v1/marcacoes')[0]);
    }

    public function testContaPorVerificarELimiteDeReservas(): void
    {
        $c = $this->utente();
        $this->db->executar('UPDATE utentes SET email_verificado_em = NULL');
        [$estado, $r] = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga(8)]);
        self::assertSame([403, 'CONTA_NAO_VERIFICADA'], [$estado, $r['erro']['codigo']], $c->corpo);
        self::assertSame(422, $c->api('marcacoes/reservar', ['vaga_id' => 'x'])[0]);
        for ($i = 0; $i < 8; $i++) {
            self::assertSame(409, $c->api('marcacoes/reservar', ['vaga_id' => 0])[0]);
        }
        self::assertSame(429, $c->api('marcacoes/reservar', ['vaga_id' => 0])[0]);
    }

    public function testOLoginVoltaAoPassoOndeEstava(): void
    {
        $c = $this->cliente();
        self::assertSame(302, $c->pedir('GET', "/marcar?posto={$this->posto}&servico={$this->servico}")[0]);
        self::assertStringContainsString(rawurlencode("/marcar?posto={$this->posto}&servico={$this->servico}"), $c->cabecalhos['location']);
    }

    /** RNF: 50 pedidos para uma hora com 2 lugares dão exactamente 2 marcações. */
    public function testCinquentaPessoasParaDoisLugares(): void
    {
        $vaga = $this->vaga(8);
        $processos = array_fill(0, 10, []);
        for ($n = 0; $n < 50; $n++) {
            $processos[$n % 10][] = $this->inserirUtente($n) . ":{$vaga}";
        }
        $contagem = array_count_values($this->aoMesmoTempo($processos));
        ksort($contagem);
        self::assertSame(['OK' => 2, 'VAGA_ESGOTADA' => 48], $contagem);
        self::assertSame(2, (int) $this->db->valor('SELECT ocupadas FROM vagas WHERE id = ?', [$vaga]));
        self::assertSame(2, (int) $this->db->valor("SELECT COUNT(*) FROM marcacoes WHERE estado = 'CONFIRMADA'"));
    }

    /** T-08: a mesma pessoa em vários separadores, para dias diferentes da mesma semana. */
    public function testT08PedidosSimultaneosDaMesmaPessoa(): void
    {
        $utente = $this->inserirUtente(1);
        for ($volta = 0; $volta < 3; $volta++) {
            $processos = [];
            for ($dia = 7; $dia < 13; $dia++) {
                $processos[] = ["{$utente}:" . $this->vaga($dia)];
            }
            $resultados = $this->aoMesmoTempo($processos);
            self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM marcacoes WHERE estado = 'CONFIRMADA'"), implode(', ', $resultados));
            self::assertSame(1, count(array_keys($resultados, 'OK', true)));
            // Os outros perderam a semana, ou a reserva foi substituída antes de a confirmarem.
            self::assertSame([], array_diff($resultados, ['OK', 'LIMITE_SEMANAL_ATINGIDO', 'RESERVA_EXPIRADA']));
            self::assertSame(1, (int) $this->db->valor('SELECT SUM(ocupadas) FROM vagas'));
            $this->db->executar('DELETE FROM notificacoes');
            $this->db->executar('DELETE FROM marcacao_historico');
            $this->db->executar('DELETE FROM marcacoes');
            $this->db->executar('UPDATE vagas SET ocupadas = 0');
        }
    }

    /** RN-22: quem marca enquanto o gestor bloqueia o dia não pode ficar com uma marcação num posto fechado. */
    public function testBloquearEnquantoSeMarca(): void
    {
        $autor = $this->criarFuncionario('Administrador');
        $processos = [];
        for ($n = 0; $n < 6; $n++) {
            foreach ([0, 1, 2] as $m) {
                $processos[$n][] = $this->inserirUtente($n * 3 + $m) . ':' . $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND data = ? ORDER BY hora_inicio LIMIT 1 OFFSET ' . $m * 2, [$this->posto, $this->data(8)]);
            }
        }
        $dia = $this->data(8);
        $feito = null;
        $resultados = $this->aoMesmoTempo($processos, function () use ($dia, $autor, &$feito): void {
            $feito = App::contentor()->get(BloqueioService::class)->criar(
                ['posto_id' => (string) $this->posto, 'inicio' => "{$dia}T00:00", 'fim' => "{$dia}T23:00", 'motivo' => 'Obras', 'accao_marcacoes' => 'CANCELAR'],
                Ambito::de(['ambito' => 'GLOBAL']),
                $autor,
            );
        });
        self::assertSame([], array_diff($resultados, ['OK', 'VAGA_ESGOTADA', 'RESERVA_EXPIRADA']), implode(', ', $resultados));
        self::assertSame(count(array_keys($resultados, 'OK', true)), $feito['canceladas']);
        self::assertSame(0, (int) $this->db->valor("SELECT COUNT(*) FROM marcacoes WHERE estado IN ('RESERVADA', 'CONFIRMADA')"));
        self::assertSame(0, (int) $this->db->valor('SELECT SUM(ocupadas) FROM vagas'));
    }

    /** CA-C3: vinte pedidos para o mesmo médico, à mesma hora e em dois serviços, dão uma só marcação. "O primeiro disponível" enche os dois médicos. */
    public function testVintePessoasParaOMesmoMedico(): void
    {
        $exame = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]), 'codigo' => 'SRV-E', 'letra_senha' => 'Y', 'nome' => 'Exame', 'duracao_min' => 30]);
        $this->db->executar('UPDATE servicos SET com_profissional = 1 WHERE id IN (?, ?)', [$this->servico, $exame]);
        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $exame, 'quota_walkin_pct' => 0]);
        $medicos = [];
        foreach ([$this->balcoes[0] => 'Dr.ª Ana', $this->balcoes[1] => 'Dr. Rui'] as $balcao => $nome) {
            $this->db->inserir('balcao_servicos', ['balcao_id' => $balcao, 'servico_id' => $exame]);
            $medicos[] = $id = $this->db->inserir('profissionais', ['nome' => $nome]);
            foreach ([$this->servico, $exame] as $servico) {
                $this->db->inserir('profissional_servicos', ['profissional_id' => $id, 'servico_id' => $servico]);
            }
            foreach (range(1, 7) as $dia) {
                $this->db->inserir('horarios_profissional', ['profissional_id' => $id, 'posto_id' => $this->posto, 'dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '10:00']);
            }
        }
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $vaga = fn (int $servico, int $dia): int => (int) $this->db->valor("SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND profissional_id = ? AND data = ? AND hora_inicio = '08:00'", [$this->posto, $servico, $medicos[0], $this->data($dia)]);

        $processos = array_fill(0, 10, []);
        for ($n = 0; $n < 20; $n++) {
            $processos[$n % 10][] = $this->inserirUtente($n) . ':' . $vaga($n % 2 === 0 ? $this->servico : $exame, 8);
        }
        for (; $n < 40; $n++) {
            $processos[$n % 10][] = $this->inserirUtente($n) . ':' . $vaga($this->servico, 9) . ':primeiro';
        }
        $contagem = array_count_values($this->aoMesmoTempo($processos));
        ksort($contagem);
        self::assertSame(['OK' => 3, 'VAGA_ESGOTADA' => 37], $contagem);
        self::assertSame([$medicos[0]], array_map(intval(...), array_column($this->db->linhas('SELECT profissional_id FROM marcacoes WHERE data = ?', [$this->data(8)]), 'profissional_id')));
        self::assertSame($medicos, array_map(intval(...), array_column($this->db->linhas('SELECT profissional_id FROM marcacoes WHERE data = ? ORDER BY profissional_id', [$this->data(9)]), 'profissional_id')));
    }

    /**
     * @param list<list<string>> $processos pares utente:vaga de cada processo
     * @param (callable(): void)|null $aqui corre neste processo, pouco depois do arranque dos outros
     * @return list<string>
     */
    private function aoMesmoTempo(array $processos, ?callable $aqui = null): array
    {
        $arranque = (string) (microtime(true) + 2.5);
        $abertos = [];
        foreach ($processos as $pares) {
            $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/concorrencia.php', $arranque, ...$pares], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tubos);
            self::assertIsResource($p);
            $abertos[] = [$p, $tubos[1]];
        }
        if ($aqui !== null) {
            usleep(max(0, (int) (((float) $arranque + 0.03 - microtime(true)) * 1_000_000)));
            $aqui();
        }
        $linhas = [];
        foreach ($abertos as [$p, $tubo]) {
            array_push($linhas, ...explode("\n", trim((string) stream_get_contents($tubo))));
            fclose($tubo);
            proc_close($p);
        }

        return array_map(trim(...), $linhas);
    }

    private function verificado(int $n = 1): Cliente
    {
        $cliente = $this->utente($n);
        $this->db->executar('UPDATE utentes SET email_verificado_em = NOW()');

        return $cliente;
    }

    private function inserirUtente(int $n): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => sprintf('%09dLA042', $n),
            'data_nascimento' => '1990-01-01', 'email' => "u{$n}@siga.test", 'telemovel' => sprintf('9239%05d', $n), 'senha_hash' => 'x',
            'aceitou_termos_em' => '2026-01-01 00:00:00', 'email_verificado_em' => '2026-01-01 00:00:00']);
    }

    /** @param int $dia 0 é a segunda-feira da próxima semana */
    private function data(int $dia): string
    {
        return (new DateTimeImmutable('monday next week'))->modify("+{$dia} days")->format('Y-m-d');
    }

    private function vaga(int $dia): int
    {
        return (int) $this->db->valor("SELECT id FROM vagas WHERE posto_id = ? AND data = ? AND hora_inicio = '08:00'", [$this->posto, $this->data($dia)]);
    }
}
