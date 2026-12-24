<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Fila\Services\AparelhoService;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Fila\Services\PainelService;
use App\Modules\Fila\Services\SenhaService;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use DateTimeZone;

/** Recepção, balcão e fecho do dia (RF-30 a RF-37, RN-06, RN-20, RN-21). */
final class FilaTest extends CasoComBase
{
    use ConfiguraPosto;

    private Ambito $global;
    private DateTimeZone $fuso;
    /** @var list<int> */
    private array $atendentes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        // Para os testes não dependerem da hora a que correm, o posto fica num fuso onde agora é meio-dia.
        $diferenca = 12 - (int) gmdate('G');
        $this->fuso = new DateTimeZone($diferenca === 0 ? 'Etc/GMT' : sprintf('Etc/GMT%+d', -$diferenca));
        $this->db->actualizar('postos', $this->posto, ['fuso_horario' => $this->fuso->getName()]);
        $this->db->executar('DELETE FROM feriados');
        $this->db->executar('UPDATE posto_servicos SET quota_walkin_pct = 20 WHERE posto_id = ?', [$this->posto]);
        $this->db->executar('UPDATE servicos SET permite_walkin = 1 WHERE id = ?', [$this->servico]);
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        foreach ([1, 2] as $n) {
            $this->atendentes[$n] = $this->db->inserir('funcionarios', ['nome' => "Atendente {$n}", 'email' => "a{$n}@siga.test", 'senha_hash' => 'x',
                'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Atendente'")]);
        }
    }

    public function testCheckinPelaHoraMarcada(): void
    {
        $id = $this->marcada('+10 minutes');
        $visto = $this->senhas()->consultar(['codigo' => ' ' . strtolower($this->codigo($id)), 'posto_id' => $this->posto], $this->global);
        self::assertSame(['a_horas', 'checkin', 'Teste'], [$visto['situacao'], $visto['accao'], $visto['nome']]);

        $talao = $this->checkin($id);
        self::assertSame(['Z001', 0, null], [$talao['numero'], $talao['a_frente'], $talao['minutos']]);
        self::assertStringStartsWith('data:image/svg+xml', $talao['qr']);
        self::assertSame('EM_FILA', $this->estado($id));
        self::assertNotNull($this->db->valor('SELECT checkin_em FROM marcacoes WHERE id = ?', [$id]));
        $ordem = new DateTimeImmutable((string) $this->db->valor('SELECT ordem_em FROM senhas WHERE id = ?', [$talao['id']]));
        self::assertEqualsWithDelta(time() + 600, $ordem->getTimestamp(), 60);

        // O mesmo código outra vez: a mesma senha, para voltar a imprimir.
        self::assertSame($talao['id'], $this->checkin($id)['id']);
        self::assertSame(1, $this->contar('senhas'));
    }

    public function testCodigoQrTemDeTerAAssinaturaCerta(): void
    {
        $id = $this->marcada('+10 minutes');
        $qr = App::contentor()->get(ComprovativoService::class)->conteudoQr($this->codigo($id));
        $dados = ['posto_id' => $this->posto];
        self::assertSame('checkin', $this->senhas()->consultar($dados + ['codigo' => $qr], $this->global)['accao']);
        // Um leitor com o teclado noutro idioma troca o hífen.
        self::assertSame('checkin', $this->senhas()->consultar($dados + ['codigo' => str_replace('-', "'", $qr)], $this->global)['accao']);
        $this->recusa('CODIGO_DESCONHECIDO', fn () => $this->senhas()->consultar($dados + ['codigo' => substr($qr, 0, -1) . (str_ends_with($qr, '0') ? '1' : '0')], $this->global));
        $this->recusa('CODIGO_DESCONHECIDO', fn () => $this->senhas()->consultar($dados + ['codigo' => 'NAO-EXISTE'], $this->global));
    }

    public function testCheckinForaDaJanela(): void
    {
        $cedo = $this->marcada('+3 hours');
        $this->recusa('CHECKIN_RECUSADO', fn () => $this->checkin($cedo));
        self::assertSame('CONFIRMADA', $this->estado($cedo));
        self::assertSame('Z001', $this->checkin($cedo, ['forcar' => true])['numero']);

        // Atrasado, mas dentro da tolerância: conta a hora de chegada.
        $pouco = $this->marcada('-10 minutes', 2);
        $senha = $this->checkin($pouco)['id'];
        self::assertEqualsWithDelta(time(), strtotime((string) $this->db->valor('SELECT ordem_em FROM senhas WHERE id = ?', [$senha])), 5);

        // Fora da tolerância: senha prioritária sem gastar a quota, e a marcação fica como está. Forçar não chega.
        $muito = $this->marcada('-50 minutes', 3);
        $this->recusa('CHECKIN_RECUSADO', fn () => $this->checkin($muito, ['forcar' => true]));
        $talao = $this->senhas()->presencial(['codigo' => $this->codigo($muito), 'posto_id' => $this->posto], $this->global);
        self::assertTrue($talao['prioritario']);
        self::assertSame('CONFIRMADA', $this->estado($muito));
        self::assertSame(3, $this->senhas()->servicosPresenciais($this->posto, $this->global)[0]['restantes']);
        self::assertSame($talao['id'], $this->checkin($muito)['id']);

        $cancelada = $this->marcada('+10 minutes', 4, 'CANCELADA');
        $this->recusa('CHECKIN_RECUSADO', fn () => $this->checkin($cancelada));
        $this->recusa('CHECKIN_RECUSADO', fn () => $this->senhas()->presencial(['codigo' => $this->codigo($cancelada), 'posto_id' => $this->posto], $this->global));
    }

    public function testOutroPostoOuOutroDiaNaoMostraOsDadosDaPessoa(): void
    {
        $id = $this->marcada('+10 minutes');
        $outro = $this->db->inserir('postos', ['entidade_id' => $this->db->valor('SELECT entidade_id FROM postos WHERE id = ?', [$this->posto]), 'codigo' => 'TST02', 'nome' => 'Outro',
            'provincia' => 'Luanda', 'municipio' => 'Kilamba', 'morada' => 'Rua 2']);
        $visto = $this->senhas()->consultar(['codigo' => $this->codigo($id), 'posto_id' => $outro], $this->global);
        self::assertSame(['outro_posto', null], [$visto['situacao'], $visto['accao']]);
        self::assertArrayNotHasKey('nome', $visto);
        self::assertStringContainsString('Posto de teste', $visto['mensagem']);

        $this->db->executar('UPDATE marcacoes SET data = data + INTERVAL 1 DAY WHERE id = ?', [$id]);
        self::assertSame('outro_dia', $this->senhas()->consultar(['codigo' => $this->codigo($id), 'posto_id' => $this->posto], $this->global)['situacao']);

        $this->expectException(NaoEncontrado::class);
        $this->senhas()->consultar(['codigo' => $this->codigo($id), 'posto_id' => $this->posto], Ambito::de(['ambito' => 'POSTO', 'postos' => [$outro]]));
    }

    public function testRn21QuotaDeSenhasSemMarcacao(): void
    {
        // 2 horas × 4 × 2 balcões = 16 lugares; 80 % arredondados para cima vão para marcações, sobram 3.
        self::assertSame(3, $this->senhas()->servicosPresenciais($this->posto, $this->global)[0]['restantes']);
        self::assertSame(['Z001', 'Z002', 'Z003'], [$this->presencial(), $this->presencial(), $this->presencial()]);
        $this->recusa('QUOTA_ESGOTADA', $this->presencial(...));
        self::assertSame(3, $this->contar('senhas'), 'a que foi recusada não fica');
        self::assertSame(0, $this->senhas()->servicosPresenciais($this->posto, $this->global)[0]['restantes']);

        $this->db->executar('UPDATE servicos SET permite_walkin = 0 WHERE id = ?', [$this->servico]);
        self::assertSame([], $this->senhas()->servicosPresenciais($this->posto, $this->global));
        $this->recusa('QUOTA_ESGOTADA', $this->presencial(...));
    }

    public function testChamarAtenderETerminar(): void
    {
        $marcada = $this->marcada('-5 minutes');
        $this->presencial();
        $this->checkin($marcada);
        $eu = $this->abrir(1);
        self::assertSame(['Z002', 'Z001'], array_column($this->balcao()->estado($eu)['fila'], 'numero'), 'primeiro quem tem marcação');

        $this->balcao()->chamarProxima($eu);
        $estado = $this->balcao()->estado($eu);
        self::assertSame(['Z002', 'CHAMADA', 1], [$estado['actual']['numero'], $estado['actual']['estado'], $estado['em_espera']]);
        $id = $estado['actual']['id'];
        $this->recusa('SENHA_ACTIVA', fn () => $this->balcao()->chamarProxima($eu));
        $this->recusa('SENHA_ACTIVA', fn () => $this->balcao()->encerrar($eu));
        $this->recusa('ESTADO_INVALIDO', fn () => $this->balcao()->terminar($id, ['resultado' => 'CONCLUIDA'], $eu));

        $this->db->actualizar('servicos', $this->servico, ['documentos_necessarios' => '["Cédula"]']);
        self::assertSame(['Cédula'], $this->balcao()->estado($eu)['actual']['documentos']);

        $this->balcao()->iniciar($id, $eu);
        self::assertSame('EM_ATENDIMENTO', $this->estado($marcada));
        $this->balcao()->terminar($id, ['resultado' => 'INCOMPLETA', 'obs' => 'Falta a cédula'], $eu);
        self::assertSame('INCOMPLETA', $this->estado($marcada));
        self::assertSame(1, $this->balcao()->estado($eu)['hoje']['atendidos']);
        self::assertSame(['EM_FILA', 'EM_ATENDIMENTO', 'INCOMPLETA'], array_column($this->db->linhas('SELECT estado_para FROM marcacao_historico WHERE marcacao_id = ? ORDER BY id', [$marcada]), 'estado_para'));

        $this->balcao()->pausar(['motivo' => 'Almoço'], $eu);
        $this->recusa('EM_PAUSA', fn () => $this->balcao()->chamarProxima($eu));
        self::assertSame('Almoço', $this->balcao()->estado($eu)['sessao']['motivo']);
        $this->balcao()->retomar($eu);
        $this->balcao()->chamarProxima($eu);
        $this->terminar($eu);
        $this->recusa('FILA_VAZIA', fn () => $this->balcao()->chamarProxima($eu));
        $this->balcao()->encerrar($eu);
        self::assertNull($this->balcao()->estado($eu)['sessao']);
        self::assertSame(3, $this->contar('sessoes_balcao'));
        $this->recusa('SEM_BALCAO_ABERTO', fn () => $this->balcao()->chamarProxima($eu));
    }

    public function testAusenteSoDepoisDeTresChamadasEContaComoFalta(): void
    {
        $marcada = $this->marcada('-5 minutes');
        $utente = (int) $this->db->valor('SELECT utente_id FROM marcacoes WHERE id = ?', [$marcada]);
        $this->db->executar('UPDATE parametros SET valor = 1 WHERE chave = \'faltas_limite\'');
        $id = $this->checkin($marcada)['id'];
        $eu = $this->abrir(1);
        $this->balcao()->chamarProxima($eu);
        $this->recusa('CHAMAR_MAIS', fn () => $this->balcao()->ausente($id, $eu));
        $this->balcao()->rechamar($id, $eu);
        $this->balcao()->rechamar($id, $eu);
        $this->recusa('CHAMADAS_ESGOTADAS', fn () => $this->balcao()->rechamar($id, $eu));
        $this->balcao()->ausente($id, $eu);
        self::assertSame('AUSENTE', $this->estado($marcada));
        self::assertNull($this->balcao()->estado($eu)['actual']);
        self::assertNotNull($this->db->valor('SELECT suspenso_ate FROM utentes WHERE id = ?', [$utente]), 'RN-06');

        // Quem veio sem marcação não tem conta para penalizar.
        $this->presencial();
        $this->balcao()->chamarProxima($eu);
        $id = $this->balcao()->estado($eu)['actual']['id'];
        $this->balcao()->rechamar($id, $eu);
        $this->balcao()->rechamar($id, $eu);
        $this->balcao()->ausente($id, $eu);
        self::assertSame('AUSENTE', $this->db->valor('SELECT estado FROM senhas WHERE id = ?', [$id]));
    }

    public function testTransferirMantemOLugarEAMarcacao(): void
    {
        $outro = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]), 'codigo' => 'SRV-U',
            'letra_senha' => 'Z', 'nome' => 'Outro serviço', 'duracao_min' => 10]);
        $marcada = $this->marcada('-5 minutes');
        $talao = $this->checkin($marcada);
        $token = substr($talao['url'], -32);
        $eu = $this->abrir(1);
        $this->balcao()->chamarProxima($eu);
        $this->balcao()->iniciar($talao['id'], $eu);
        $this->recusa('SEM_BALCAO', fn () => $this->balcao()->transferir($talao['id'], ['servico_id' => $outro], $eu));

        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $outro]);
        $this->db->inserir('balcao_servicos', ['balcao_id' => $this->balcoes[1], 'servico_id' => $outro]);
        self::assertSame([['id' => $outro, 'nome' => 'Outro serviço']], $this->balcao()->estado($eu)['transferir']);
        self::assertSame('Z002', $this->balcao()->transferir($talao['id'], ['servico_id' => $outro], $eu), 'a mesma letra não repete o número');
        self::assertSame('EM_FILA', $this->estado($marcada));
        $senhas = $this->db->linhas('SELECT estado, marcacao_id, ordem_em FROM senhas ORDER BY id');
        self::assertSame(['TRANSFERIDA', null, 'EM_ESPERA', $marcada], [$senhas[0]['estado'], $senhas[0]['marcacao_id'], $senhas[1]['estado'], (int) $senhas[1]['marcacao_id']]);
        self::assertSame($senhas[0]['ordem_em'], $senhas[1]['ordem_em']);
        self::assertSame(['Z002', 'EM_ESPERA'], array_slice(array_values(array_intersect_key(App::contentor()->get(PainelService::class)->acompanhar($token), ['numero' => 1, 'estado' => 1])), 0, 2));

        self::assertSame([], $this->balcao()->estado($eu)['fila'], 'o balcão 1 não faz este serviço');
        $colega = $this->abrir(2);
        $this->balcao()->chamarProxima($colega);
        $this->terminar($colega);
        self::assertSame('CONCLUIDA', $this->estado($marcada));
    }

    public function testUmBalcaoPorPessoaEUmaPessoaPorBalcao(): void
    {
        $eu = $this->abrir(1);
        $this->recusa('BALCAO_ABERTO', fn () => $this->balcao()->abrir(['balcao_id' => $this->balcoes[1]], $eu, $this->global));
        $ocupar = fn (bool $sim) => $this->balcao()->abrir(['balcao_id' => $this->balcoes[0], 'substituir' => $sim], $this->atendentes[2], $this->global);
        $this->recusa('BALCAO_OCUPADO', fn () => $ocupar(false));

        $this->presencial();
        $this->balcao()->chamarProxima($eu);
        $senha = $this->balcao()->estado($eu)['actual']['id'];
        $this->recusa('BALCAO_OCUPADO', fn () => $ocupar(true)); // está a atender
        $this->terminar($eu);
        $ocupar(true);
        self::assertNull($this->balcao()->estado($eu)['sessao']);
        self::assertSame('1', $this->balcao()->estado($this->atendentes[2])['sessao']['balcao']);
        $this->recusa('SEM_BALCAO_ABERTO', fn () => $this->balcao()->rechamar($senha, $eu));

        $this->expectException(NaoEncontrado::class);
        $this->balcao()->abrir(['balcao_id' => $this->balcoes[1]], $eu, Ambito::de(['ambito' => 'POSTO', 'postos' => []]));
    }

    public function testFechoDoDiaNaoPenalizaQuemEsperou(): void
    {
        $eu = $this->abrir(1);
        $aAtender = $this->marcada('-9 minutes');
        $this->checkin($aAtender);
        $this->balcao()->chamarProxima($eu);
        $this->balcao()->iniciar($this->balcao()->estado($eu)['actual']['id'], $eu);
        $espera = $this->marcada('-5 minutes', 2);
        $this->checkin($espera);
        self::assertSame(0, $this->desfazer(function (): int {
            $this->db->executar('UPDATE senhas SET data = CURDATE()');

            return $this->balcao()->fecharDiasAnteriores();
        }), 'o dia de hoje não se fecha');

        $this->db->executar('UPDATE senhas SET data = CURDATE() - INTERVAL 1 DAY');
        $this->db->executar('UPDATE sessoes_balcao SET inicio = inicio - INTERVAL 2 DAY');
        self::assertSame(2, $this->balcao()->fecharDiasAnteriores());
        self::assertSame(['CONCLUIDA', 'CANCELADA'], [$this->estado($aAtender), $this->estado($espera)]);
        self::assertSame(['CONCLUIDA', 'CANCELADA'], array_column($this->db->linhas('SELECT estado FROM senhas ORDER BY id'), 'estado'));
        self::assertNull($this->balcao()->estado($eu)['sessao']);
        self::assertSame(0, $this->balcao()->fecharDiasAnteriores());
    }

    public function testAparelhoServeQuemChegaAHorasESemDadosPessoais(): void
    {
        $aparelho = App::contentor()->get(AparelhoService::class);
        $posto = (array) $this->db->linha('SELECT * FROM postos WHERE id = ?', [$this->posto]);
        $aHoras = $this->marcada('+10 minutes');
        $this->marcada('+3 hours', 2);
        $this->marcada('-1 hour', 3, 'FALTOU');
        $this->marcada('+20 minutes', 4, 'CANCELADA');

        // Bastam os últimos quatro caracteres, e a resposta não diz de quem é a marcação.
        $m = $aparelho->consultar($posto, '0001');
        self::assertSame(['codigo', 'situacao', 'pode', 'mensagem', 'servico', 'hora'], array_keys($m));
        self::assertTrue($m['pode']);
        self::assertSame([false, false, false], array_map(static fn (string $c): bool => $aparelho->consultar($posto, $c)['pode'], ['0002', '0003', '0004']));
        $this->recusa('CODIGO_DESCONHECIDO', fn () => $aparelho->consultar($posto, '9999'));
        $this->recusa('CHECKIN_RECUSADO', fn () => $aparelho->senha($posto, ['codigo' => '0002', 'forcar' => true]));
        $this->recusa('CHECKIN_RECUSADO', fn () => $aparelho->senha($posto, ['codigo' => '0003']));

        $chegadas = $this->senhas()->recepcao($this->posto, $this->global)['chegadas'];
        self::assertSame(['TST01-2612-0003' => true, 'TST01-2612-0001' => false, 'TST01-2612-0002' => false], array_column($chegadas, 'faltou', 'codigo'));

        $talao = $aparelho->senha($posto, ['codigo' => '0001', 'prioridade' => true]);
        self::assertSame('EM_FILA', $this->estado($aHoras));
        self::assertSame($talao['numero'], $aparelho->senha($posto, ['codigo' => '0001'])['numero'], 'quem perdeu o talão recebe a mesma senha');
        self::assertSame(['APARELHO', 0, 1], array_values((array) $this->db->linha('SELECT origem, prioritario, prioridade_pedida FROM senhas')));
        self::assertCount(2, $this->senhas()->recepcao($this->posto, $this->global)['chegadas']);
    }

    public function testPrioridadeSoSeMudaAQuemEspera(): void
    {
        $this->presencial();
        $id = (int) $this->db->valor('SELECT id FROM senhas');
        $this->senhas()->prioridade($id, true, $this->global);
        self::assertSame(1, (int) $this->db->valor('SELECT prioritario FROM senhas'));
        self::assertSame('Z001', $this->senhas()->segundaVia($id, $this->global)['numero']);

        $eu = $this->abrir(1);
        $this->balcao()->chamarProxima($eu);
        $this->balcao()->iniciar($id, $eu);
        try {
            $this->senhas()->prioridade($id, false, $this->global);
            self::fail('a senha já está a ser atendida');
        } catch (ErroDominio | NaoEncontrado) {
            self::assertSame(1, (int) $this->db->valor('SELECT prioritario FROM senhas'));
        }
    }

    private function senhas(): SenhaService
    {
        return App::contentor()->get(SenhaService::class);
    }

    private function balcao(): BalcaoService
    {
        return App::contentor()->get(BalcaoService::class);
    }

    private function abrir(int $n): int
    {
        $this->balcao()->abrir(['balcao_id' => $this->balcoes[$n - 1]], $this->atendentes[$n], $this->global);

        return $this->atendentes[$n];
    }

    private function terminar(int $funcionario): void
    {
        $id = $this->balcao()->estado($funcionario)['actual']['id'];
        $this->balcao()->iniciar($id, $funcionario);
        $this->balcao()->terminar($id, ['resultado' => 'CONCLUIDA'], $funcionario);
    }

    /** @param array<string, mixed> $mais @return array<string, mixed> */
    private function checkin(int $marcacao, array $mais = []): array
    {
        return $this->senhas()->checkin($mais + ['codigo' => $this->codigo($marcacao), 'posto_id' => $this->posto], $this->global);
    }

    private function presencial(): string
    {
        return $this->senhas()->presencial(['posto_id' => $this->posto, 'servico_id' => $this->servico], $this->global)['numero'];
    }

    /** Marcação para hoje, à hora do posto, com uma vaga só para ela. */
    private function marcada(string $quando, int $n = 1, string $estado = 'CONFIRMADA'): int
    {
        $hora = new DateTimeImmutable($quando, $this->fuso);
        $utente = $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => "99999999{$n}LA04{$n}", 'data_nascimento' => '1990-01-01',
            'email' => "u{$n}@siga.test", 'telemovel' => "92399999{$n}", 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
        $vaga = $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => $hora->format('Y-m-d'), 'hora_inicio' => $hora->format('H:i:00'),
            'hora_fim' => $hora->modify('+15 minutes')->format('H:i:00'), 'capacidade' => 1, 'ocupadas' => 1]);

        return $this->db->inserir('marcacoes', ['codigo' => sprintf('TST01-2612-%04d', $n), 'utente_id' => $utente, 'posto_id' => $this->posto, 'servico_id' => $this->servico, 'vaga_id' => $vaga,
            'data' => $hora->format('Y-m-d'), 'hora' => $hora->format('H:i:00'), 'ano_semana' => SemanaIso::chave($hora), 'estado' => $estado, 'nome_snapshot' => 'Teste', 'documento_snapshot' => 'x']);
    }

    private function codigo(int $marcacao): string
    {
        return (string) $this->db->valor('SELECT codigo FROM marcacoes WHERE id = ?', [$marcacao]);
    }

    private function estado(int $marcacao): string
    {
        return (string) $this->db->valor('SELECT estado FROM marcacoes WHERE id = ?', [$marcacao]);
    }

    private function contar(string $tabela): int
    {
        return (int) $this->db->valor("SELECT COUNT(*) FROM {$tabela}");
    }

    /** @param callable(): mixed $accao */
    private function desfazer(callable $accao): mixed
    {
        return $this->db->simular($accao);
    }

    /** @param callable(): mixed $accao */
    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $this->desfazer($accao);
            self::fail("Devia dar {$codigo}.");
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);
        }
    }
}
