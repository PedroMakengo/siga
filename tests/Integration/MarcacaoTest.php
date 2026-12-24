<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Marcacao\Services\ExpirarReservas;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use PDOException;

/** Regras das marcações: T-01 a T-15 do SDD 13 (menos T-08, em MarcacaoHttpTest), RN-02 a RN-08, RN-11 e RN-12. */
final class MarcacaoTest extends CasoComBase
{
    use ConfiguraPosto;

    private int $utente;
    /** Segunda-feira da próxima semana. */
    private DateTimeImmutable $segunda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $this->segunda = new DateTimeImmutable('monday next week');
        $this->gerar($this->posto);
        $this->utente = $this->criarUtente();
    }

    public function testT01PrimeiraMarcacaoDaSemana(): void
    {
        $id = $this->marcarNoDia(1);
        $m = $this->linha($id);
        self::assertSame(['CONFIRMADA', 1, SemanaIso::chave($this->segunda)], [$m['estado'], (int) $m['ordem_semanal'], (int) $m['ano_semana']]);
        self::assertMatchesRegularExpression('/^TST01-\d{4}-[2-9A-HJKMNP-Z]{4}$/', $m['codigo']);
        self::assertSame('Utente 1', $m['nome_snapshot']);
        self::assertNull($m['expira_em']);
        self::assertSame(1, $this->ocupadas(1));
        self::assertSame(['RESERVADA', 'CONFIRMADA'], $this->historico($id));
        self::assertSame(2, (int) $this->db->valor("SELECT COUNT(*) FROM notificacoes WHERE modelo_chave = 'marcacao_confirmada'"));
    }

    public function testT02ET03MesmoServicoNaMesmaSemanaEmQualquerPosto(): void
    {
        $id = $this->marcarNoDia(1);
        $erro = $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcarNoDia(3));
        self::assertSame($id, $erro->detalhes['marcacao_conflito']['id']);
        self::assertTrue($erro->detalhes['marcacao_conflito']['pode_cancelar']);
        self::assertSame(0, $this->ocupadas(3));

        $outro = $this->outroPosto();
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->servico()->reservar($this->utente, $this->vaga(3, posto: $outro)));
    }

    public function testT04CancelarLibertaVagaESemana(): void
    {
        $id = $this->marcarNoDia(1);
        $this->servico()->cancelar($this->utente, $id, 'Não posso ir');
        $m = $this->linha($id);
        self::assertSame(['CANCELADA', null, 'UTENTE', 'Não posso ir'], [$m['estado'], $m['ordem_semanal'], $m['cancelada_por'], $m['motivo_cancelamento']]);
        self::assertSame(0, $this->ocupadas(1));
        self::assertSame(1, (int) $this->linha($this->marcarNoDia(1))['ordem_semanal']);
        $this->recusa('ESTADO_INVALIDO', fn () => $this->servico()->cancelar($this->utente, $id, null));
        self::assertSame(1, $this->ocupadas(1));
    }

    public function testT05ServicosDiferentesNaMesmaSemana(): void
    {
        $this->marcarNoDia(1);
        $outro = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]),
            'codigo' => 'SRV-U', 'letra_senha' => 'Y', 'nome' => 'Outro serviço', 'duracao_min' => 15, 'limite_semanal' => 1]);
        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $outro, 'quota_walkin_pct' => 0]);
        foreach ($this->balcoes as $balcao) {
            $this->db->inserir('balcao_servicos', ['balcao_id' => $balcao, 'servico_id' => $outro]);
        }
        $this->gerar($this->posto);
        $vaga = (int) $this->db->valor('SELECT id FROM vagas WHERE servico_id = ? AND data = ? ORDER BY hora_inicio LIMIT 1', [$outro, $this->data(1)]);
        self::assertGreaterThan(0, $this->servico()->reservar($this->utente, $vaga));
    }

    public function testT06DomingoESegundaSaoSemanasDiferentes(): void
    {
        $this->marcarNoDia(6);
        self::assertSame('CONFIRMADA', $this->linha($this->marcarNoDia(7))['estado']);
    }

    public function testT07ASemanaPodeAtravessarOAno(): void
    {
        $ano = (int) date('Y') + 1;
        while (SemanaIso::chave(new DateTimeImmutable("{$ano}-12-31")) !== SemanaIso::chave(new DateTimeImmutable($ano + 1 . '-01-02'))) {
            $ano++;
        }
        $this->db->executar("UPDATE parametros SET valor = '3000' WHERE chave = 'antecedencia_max_dias'");
        $this->db->executar('DELETE FROM feriados');
        $gerador = App::contentor()->get(GeradorVagas::class);
        $gerador->gerar($this->posto, "{$ano}-12-31", $ano + 1 . '-01-02');
        $this->confirmar($this->servico()->reservar($this->utente, $this->vagaEm("{$ano}-12-31")));
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->servico()->reservar($this->utente, $this->vagaEm($ano + 1 . '-01-02')));
    }

    public function testT09ConcluidaContinuaAContar(): void
    {
        $id = $this->marcarNoDia(1);
        $this->db->executar("UPDATE marcacoes SET estado = 'CONCLUIDA' WHERE id = ?", [$id]);
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcarNoDia(3));
    }

    public function testT10ReservaExpiradaNaoContaELibertaAVaga(): void
    {
        $id = $this->servico()->reservar($this->utente, $this->vaga(1));
        self::assertSame(1, $this->ocupadas(1));
        $this->db->executar('UPDATE marcacoes SET expira_em = NOW() - INTERVAL 1 SECOND WHERE id = ?', [$id]);
        $this->recusa('RESERVA_EXPIRADA', fn () => $this->confirmar($id));

        // A consulta de horas liberta-a, mesmo sem o cron.
        $horas = App::contentor()->get(DisponibilidadeService::class)->horas($this->posto, $this->servico, $this->data(1));
        self::assertSame(2, $horas[0]['livres']);
        self::assertSame(['EXPIRADA', null], [$this->linha($id)['estado'], $this->linha($id)['ordem_semanal']]);
        self::assertSame('SISTEMA', $this->db->valor("SELECT actor_tipo FROM marcacao_historico WHERE marcacao_id = ? AND estado_para = 'EXPIRADA'", [$id]));
        self::assertSame(0, App::contentor()->get(ExpirarReservas::class)->expirar());
        $this->recusa('RESERVA_EXPIRADA', fn () => $this->confirmar($id));
        $this->marcarNoDia(3);
    }

    public function testT11ET12Reagendar(): void
    {
        $id = $this->marcarNoDia(1);
        $codigo = $this->linha($id)['codigo'];
        $this->servico()->reagendar($this->utente, $id, $this->vaga(4));
        $m = $this->linha($id);
        self::assertSame([$codigo, $this->data(4), 1, 1], [$m['codigo'], $m['data'], (int) $m['reagendamentos'], (int) $m['ordem_semanal']]);
        self::assertSame([0, 1], [$this->ocupadas(1), $this->ocupadas(4)]);

        $this->marcarNoDia(8);
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->servico()->reagendar($this->utente, $id, $this->vaga(10)));
        self::assertSame([$this->data(4), 1], [$this->linha($id)['data'], $this->ocupadas(4)]);
        $this->recusa('MESMA_VAGA', fn () => $this->servico()->reagendar($this->utente, $id, $this->vaga(4)));

        $this->servico()->reagendar($this->utente, $id, $this->vaga(5));
        $this->recusa('MAX_REAGENDAMENTOS', fn () => $this->servico()->reagendar($this->utente, $id, $this->vaga(1)));
        self::assertFalse($this->servico()->ver($this->utente, $id)['pode_reagendar']);
    }

    public function testReagendarParaVagaEsgotadaMantemAMarcacao(): void
    {
        $id = $this->marcarNoDia(1);
        $this->db->executar('UPDATE vagas SET ocupadas = capacidade WHERE id = ?', [$this->vaga(3)]);
        $this->recusa('VAGA_ESGOTADA', fn () => $this->servico()->reagendar($this->utente, $id, $this->vaga(3)));
        self::assertSame([$this->data(1), 1], [$this->linha($id)['data'], $this->ocupadas(1)]);

        $outro = $this->outroPosto();
        $this->expectException(NaoEncontrado::class);
        $this->servico()->reagendar($this->utente, $id, $this->vaga(3, posto: $outro));
    }

    public function testT13LimiteDeDuasPorSemana(): void
    {
        $this->db->executar('UPDATE servicos SET limite_semanal = 2 WHERE id = ?', [$this->servico]);
        $primeira = $this->marcarNoDia(1);
        self::assertSame(2, (int) $this->linha($this->marcarNoDia(2))['ordem_semanal']);
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcarNoDia(3));

        // Ao cancelar a primeira, fica livre o número 1, e não o 3.
        $this->servico()->cancelar($this->utente, $primeira, null);
        self::assertSame(1, (int) $this->linha($this->marcarNoDia(3))['ordem_semanal']);
    }

    public function testT14SemLimite(): void
    {
        $this->db->executar('UPDATE servicos SET limite_semanal = 0 WHERE id = ?', [$this->servico]);
        foreach ([1, 1, 2] as $dia) {
            self::assertNull($this->linha($this->marcarNoDia($dia))['ordem_semanal']);
        }
    }

    /** O ecrã de marcação ao balcão é de outro sprint. O índice já impede a segunda, seja quem for a gravá-la. */
    public function testT15OIndiceUnicoValeParaQualquerOrigem(): void
    {
        $m = $this->linha($this->marcarNoDia(1));
        unset($m['id']);
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('uq_limite_semanal');
        $this->db->inserir('marcacoes', ['codigo' => 'OUTRO', 'idempotency_key' => null, 'vaga_id' => $this->vaga(3), 'data' => $this->data(3)] + $m);
    }

    public function testRn07ReservaNovaSubstituiAAnterior(): void
    {
        $primeira = $this->servico()->reservar($this->utente, $this->vaga(1));
        $segunda = $this->servico()->reservar($this->utente, $this->vaga(3));
        self::assertSame(['EXPIRADA', 'RESERVADA'], [$this->linha($primeira)['estado'], $this->linha($segunda)['estado']]);
        self::assertSame([0, 1], [$this->ocupadas(1), $this->ocupadas(3)]);

        $this->servico()->libertarReserva($this->utente, $segunda);
        $this->servico()->libertarReserva($this->utente, $segunda);
        self::assertSame(0, $this->ocupadas(3));
    }

    public function testRn08SoHaTantasMarcacoesComoBalcoes(): void
    {
        $this->marcarNoDia(1);
        $this->servico()->reservar($this->criarUtente(2), $this->vaga(1));
        $this->recusa('VAGA_ESGOTADA', fn () => $this->servico()->reservar($this->criarUtente(3), $this->vaga(1)));
        $this->db->executar('UPDATE vagas SET bloqueada = 1 WHERE id = ?', [$this->vaga(3)]);
        $this->recusa('VAGA_ESGOTADA', fn () => $this->servico()->reservar($this->criarUtente(4), $this->vaga(3)));
    }

    /** Se um balcão fechar com a hora cheia, o lugar cancelado não pode ser dado a outra pessoa. */
    public function testCancelarNumaVagaAcimaDaCapacidadeNaoAbreLugar(): void
    {
        $id = $this->marcarNoDia(1);
        $outro = $this->criarUtente(2);
        $this->confirmar($this->servico()->reservar($outro, $this->vaga(1)), $outro);
        $this->db->executar('UPDATE balcoes SET activo = 0 WHERE id = ?', [$this->balcoes[0]]);
        $this->gerar($this->posto);
        self::assertSame([2, 1], $this->capacidades(1));

        $this->servico()->cancelar($this->utente, $id, null);
        self::assertSame([1, 1], $this->capacidades(1));
        $this->recusa('VAGA_ESGOTADA', fn () => $this->servico()->reservar($this->utente, $this->vaga(1)));
    }

    public function testRn05ForaDaJanela(): void
    {
        $this->db->executar("UPDATE parametros SET valor = '3' WHERE chave = 'antecedencia_max_dias'");
        $this->recusa('FORA_DA_JANELA', fn () => $this->servico()->reservar($this->utente, $this->vaga(9)));
        $this->db->executar("UPDATE parametros SET valor = '30' WHERE chave = 'antecedencia_max_dias'");
        $this->db->executar("UPDATE parametros SET valor = '500' WHERE chave = 'antecedencia_min_horas'");
        $this->recusa('FORA_DA_JANELA', fn () => $this->servico()->reservar($this->utente, $this->vaga(1)));
    }

    public function testRn03PrazoParaCancelarEReagendar(): void
    {
        $id = $this->marcarNoDia(1);
        // Daqui a uma hora, à hora do posto.
        $daqui = new DateTimeImmutable('+1 hour');
        $this->db->executar('UPDATE marcacoes SET data = ?, hora = ? WHERE id = ?', [$daqui->format('Y-m-d'), $daqui->format('H:i:s'), $id]);
        $this->recusa('PRAZO_CANCELAMENTO_ULTRAPASSADO', fn () => $this->servico()->cancelar($this->utente, $id, null));
        $this->recusa('PRAZO_CANCELAMENTO_ULTRAPASSADO', fn () => $this->servico()->reagendar($this->utente, $id, $this->vaga(3)));
        $m = $this->servico()->ver($this->utente, $id);
        self::assertSame([false, false], [$m['pode_cancelar'], $m['pode_reagendar']]);
    }

    public function testRn06ERn11ContaSuspensaOuPorVerificar(): void
    {
        $this->db->executar('UPDATE utentes SET suspenso_ate = NOW() + INTERVAL 5 DAY WHERE id = ?', [$this->utente]);
        self::assertSame(403, $this->recusa('CONTA_SUSPENSA', fn () => $this->marcarNoDia(1))->http);
        $this->db->executar('UPDATE utentes SET suspenso_ate = NOW() - INTERVAL 1 DAY, email_verificado_em = NULL WHERE id = ?', [$this->utente]);
        self::assertSame(403, $this->recusa('CONTA_NAO_VERIFICADA', fn () => $this->marcarNoDia(1))->http);
    }

    public function testRn09IntervaloMinimoEntreMarcacoes(): void
    {
        $this->db->executar('UPDATE servicos SET intervalo_min_dias = 5 WHERE id = ?', [$this->servico]);
        $this->marcarNoDia(6);
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcarNoDia(8));
        $this->marcarNoDia(11);
    }

    public function testRn12OsDadosFicamComoEstavamAoConfirmar(): void
    {
        $id = $this->marcarNoDia(1);
        $this->db->executar("UPDATE utentes SET nome_completo = 'Outro Nome' WHERE id = ?", [$this->utente]);
        self::assertSame('Utente 1', $this->linha($id)['nome_snapshot']);
    }

    public function testConfirmarDuasVezes(): void
    {
        $id = $this->servico()->reservar($this->utente, $this->vaga(1));
        $chave = 'aaaaaaaa-0000-4000-8000-000000000001';
        $this->servico()->confirmar($this->utente, $id, null, $chave);
        $this->servico()->confirmar($this->utente, $id, null, $chave);
        self::assertSame(['RESERVADA', 'CONFIRMADA'], $this->historico($id));
        self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM notificacoes WHERE canal = 'EMAIL' AND modelo_chave = 'marcacao_confirmada'"));
        $this->recusa('ESTADO_INVALIDO', fn () => $this->servico()->confirmar($this->utente, $id, null, 'aaaaaaaa-0000-4000-8000-000000000002'));

        // A mesma chave noutra marcação é um erro de quem chama, e não um 500.
        $this->db->executar('UPDATE servicos SET limite_semanal = 0 WHERE id = ?', [$this->servico]);
        $outra = $this->servico()->reservar($this->utente, $this->vaga(3));
        $this->recusa('ESTADO_INVALIDO', fn () => $this->servico()->confirmar($this->utente, $outra, null, $chave));
    }

    public function testNinguemMexeNaMarcacaoDeOutro(): void
    {
        $id = $this->marcarNoDia(1);
        $outro = $this->criarUtente(2);
        foreach ([
            fn () => $this->servico()->ver($outro, $id),
            fn () => $this->servico()->confirmar($outro, $id, null, 'x'),
            fn () => $this->servico()->libertarReserva($outro, $id),
            fn () => $this->servico()->cancelar($outro, $id, null),
            fn () => $this->servico()->reagendar($outro, $id, $this->vaga(3)),
        ] as $accao) {
            try {
                $accao();
                self::fail('Devia dar 404.');
            } catch (NaoEncontrado) {
                self::assertSame('CONFIRMADA', $this->linha($id)['estado']);
            }
        }
    }

    public function testCalendarioECartoes(): void
    {
        $id = $this->marcarNoDia(1);
        $disponibilidade = App::contentor()->get(DisponibilidadeService::class);
        $estado = fn (int $excepto): string => array_column($disponibilidade->dias($this->utente, $this->posto, $this->servico, substr($this->data(2), 0, 7), $excepto)['dias'], 'estado', 'data')[$this->data(2)];
        self::assertSame('limite_semanal', $estado(0));
        self::assertSame('disponivel', $estado($id));

        $posto = ['id' => $this->posto, 'fuso_horario' => 'Africa/Luanda'];
        self::assertNotNull($disponibilidade->proximaVaga([$posto], $this->servico)[$this->posto]);
        $this->db->executar('UPDATE vagas SET bloqueada = 1');
        self::assertNull($disponibilidade->proximaVaga([$posto], null)[$this->posto]);
    }

    public function testPdfECalendario(): void
    {
        $m = $this->servico()->ver($this->utente, $this->marcarNoDia(1));
        $comprovativo = App::contentor()->get(ComprovativoService::class);
        self::assertStringStartsWith('%PDF-', $comprovativo->pdf($m));

        $ics = $comprovativo->calendario(['posto' => 'Posto; com, vírgulas e um nome comprido para obrigar a dobrar a linha ção'] + $m);
        self::assertStringContainsString('DTSTART:' . str_replace('-', '', $this->data(1)) . "T070000Z\r\n", $ics); // Luanda é UTC+1
        self::assertStringContainsString('LOCATION:Posto\; com\, vírgulas', $ics);
        foreach (explode("\r\n", $ics) as $linha) {
            self::assertLessThanOrEqual(75, strlen($linha));
            self::assertTrue(mb_check_encoding($linha, 'UTF-8'));
        }
    }

    private function servico(): MarcacaoService
    {
        return App::contentor()->get(MarcacaoService::class);
    }

    private function gerar(int $posto): void
    {
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($posto);
    }

    private function marcarNoDia(int $dia): int
    {
        return $this->confirmar($this->servico()->reservar($this->utente, $this->vaga($dia)));
    }

    private function confirmar(int $id, ?int $utente = null): int
    {
        $this->servico()->confirmar($utente ?? $this->utente, $id, null, sprintf('aaaaaaaa-0000-4000-9000-%012d', $id));

        return $id;
    }

    /** @param callable(): mixed $accao */
    private function recusa(string $codigo, callable $accao): ErroDominio
    {
        try {
            $accao();
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);

            return $erro;
        }
        self::fail("Devia dar {$codigo}.");
    }

    /** @param int $dia 0 é a segunda-feira da próxima semana */
    private function data(int $dia): string
    {
        return $this->segunda->modify("+{$dia} days")->format('Y-m-d');
    }

    private function vaga(int $dia, ?int $posto = null): int
    {
        return $this->vagaEm($this->data($dia), $posto);
    }

    private function vagaEm(string $data, ?int $posto = null): int
    {
        return (int) $this->db->valor("SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND data = ? AND hora_inicio = '08:00'", [$posto ?? $this->posto, $this->servico, $data]);
    }

    private function ocupadas(int $dia): int
    {
        return (int) $this->db->valor('SELECT ocupadas FROM vagas WHERE id = ?', [$this->vaga($dia)]);
    }

    /** @return list<int> capacidade e capacidade prevista */
    private function capacidades(int $dia): array
    {
        return array_map(intval(...), array_values((array) $this->db->linha('SELECT capacidade, capacidade_prevista FROM vagas WHERE id = ?', [$this->vaga($dia)])));
    }

    /** @return array<string, mixed> */
    private function linha(int $id): array
    {
        return $this->db->linha('SELECT * FROM marcacoes WHERE id = ?', [$id]) ?? [];
    }

    /** @return list<string> */
    private function historico(int $id): array
    {
        return array_column($this->db->linhas('SELECT estado_para FROM marcacao_historico WHERE marcacao_id = ? ORDER BY id', [$id]), 'estado_para');
    }

    private function criarUtente(int $n = 1): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => "99999999{$n}LA04{$n}",
            'data_nascimento' => '1990-01-01', 'email' => "u{$n}@siga.test", 'telemovel' => "92399999{$n}", 'senha_hash' => 'x',
            'aceitou_termos_em' => '2026-01-01 00:00:00', 'email_verificado_em' => '2026-01-01 00:00:00']);
    }

    private function outroPosto(): int
    {
        $id = $this->db->inserir('postos', ['entidade_id' => $this->db->valor('SELECT entidade_id FROM postos WHERE id = ?', [$this->posto]),
            'codigo' => 'TST02', 'nome' => 'Outro posto', 'provincia' => 'Luanda', 'municipio' => 'X', 'morada' => 'Y']);
        $this->db->inserir('posto_servicos', ['posto_id' => $id, 'servico_id' => $this->servico, 'quota_walkin_pct' => 0]);
        for ($dia = 1; $dia <= 7; $dia++) {
            $this->db->inserir('horarios_posto', ['posto_id' => $id, 'dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '10:00']);
        }
        $balcao = $this->db->inserir('balcoes', ['posto_id' => $id, 'numero' => '1']);
        $this->db->inserir('balcao_servicos', ['balcao_id' => $balcao, 'servico_id' => $this->servico]);
        $this->gerar($id);

        return $id;
    }
}
