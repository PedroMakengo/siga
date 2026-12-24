<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Admin\Services\CadastroService;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use DateTimeImmutable;

/** Geração de vagas, bloqueios e consulta de dias e horas (RF-09, RF-55, RF-56; RN-01, RN-05, RN-08, RN-21). */
final class DisponibilidadeTest extends CasoComBase
{
    use ConfiguraPosto;

    private Ambito $global;
    private int $autor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->autor = $this->db->inserir('funcionarios', ['nome' => 'Autor', 'email' => 'autor@siga.test', 'senha_hash' => 'x',
            'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Administrador'")]);
    }

    public function testRf56GeraAteAoFimDaJanelaERepetirNaoMudaNada(): void
    {
        $r = $this->gerador()->actualizarPosto($this->posto);
        self::assertSame(['dias' => 31, 'criadas' => 31 * 8 * 2, 'alteradas' => 0, 'retiradas' => 0, 'conflitos' => 0], $r);
        self::assertSame(self::dia(30), $this->db->valor('SELECT MAX(data) FROM vagas WHERE posto_id = ?', [$this->posto]));

        self::assertSame(['dias' => 0, 'criadas' => 0, 'alteradas' => 0, 'retiradas' => 0, 'conflitos' => 0], $this->gerador()->actualizarPosto($this->posto));
    }

    public function testSimularNaoGrava(): void
    {
        self::assertSame(32, $this->gerador()->gerar($this->posto, self::dia(40), self::dia(41), null, true)['criadas']);
        self::assertSame(0, $this->contarVagas());

        // O que foi gerado à mão para lá da janela também é acertado quando a configuração muda.
        $this->gerador()->gerar($this->posto, self::dia(40), self::dia(41));
        $this->postos()->definirBalcaoActivo($this->posto, $this->balcoes[0], false, $this->global);
        self::assertSame(1, $this->capacidade(self::dia(41), '08:00'));
    }

    public function testMudarOHorarioRetiraAsVagasSemMarcacoesEBloqueiaAsOutras(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $this->marcar($this->utente(), self::dia(5), '09:45');
        $horario = array_fill(1, 7, [['inicio' => '08:00', 'fim' => '09:00']]);
        $this->postos()->definirHorario($this->posto, ['horario' => $horario], $this->global);

        self::assertSame(31 * 4 + 1, $this->contarVagas());
        self::assertSame(1, (int) $this->db->valor('SELECT bloqueada FROM vagas WHERE posto_id = ? AND ocupadas = 1', [$this->posto]));
        self::assertStringContainsString('1', $this->gerador()->aviso()['aviso']);
        self::assertSame(['08:00', '08:15', '08:30', '08:45'], array_column($this->disponibilidade()->horas($this->posto, $this->servico, self::dia(5)), 'hora'));
    }

    public function testMenosBalcoesNuncaDeixamACapacidadeAbaixoDasMarcacoes(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $this->marcar($this->utente(1), self::dia(5), '08:00');
        $this->marcar($this->utente(2), self::dia(5), '08:00');
        $this->postos()->definirBalcaoActivo($this->posto, $this->balcoes[0], false, $this->global);

        self::assertSame(2, $this->capacidade(self::dia(5), '08:00'));
        self::assertSame(1, $this->capacidade(self::dia(5), '08:15'));

        $this->postos()->definirBalcaoActivo($this->posto, $this->balcoes[1], false, $this->global);
        self::assertSame(1, $this->contarVagas(), 'sem balcões só fica a vaga com marcações');
    }

    public function testMudarADuracaoContaAsMarcacoesNasHorasAntigas(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $this->marcar($this->utente(), self::dia(5), '08:15');
        $this->db->actualizar('servicos', $this->servico, ['duracao_min' => 30]);
        $this->gerador()->actualizarTodos($this->servico);

        self::assertSame(1, $this->capacidade(self::dia(5), '08:00'), 'a marcação das 08:15 ainda ocupa um dos dois balcões');
        self::assertSame(2, $this->capacidade(self::dia(5), '08:30'));
        self::assertSame(['08:00', '08:30', '09:00', '09:30'], array_column($this->disponibilidade()->horas($this->posto, $this->servico, self::dia(5)), 'hora'));
    }

    public function testFeriadoFechaODiaSoNaProvinciaEApagaLoReabre(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $cadastros = App::contentor()->get(CadastroService::class);
        $cadastros->guardar('feriados', null, ['data' => self::dia(6), 'nome' => 'Dia de Benguela', 'provincia' => 'Benguela']);
        self::assertSame(2, $this->capacidade(self::dia(6), '08:00'));

        $id = $cadastros->guardar('feriados', null, ['data' => self::dia(6), 'nome' => 'Dia de Luanda', 'provincia' => 'Luanda']);
        self::assertSame('fechado', $this->estado(self::dia(6))['estado']);
        self::assertSame('Dia de Luanda', $this->estado(self::dia(6))['motivo']);

        $cadastros->apagar('feriados', $id);
        self::assertSame('disponivel', $this->estado(self::dia(6))['estado']);
    }

    public function testRf55BloqueiosDeBalcaoDeServicoEDoPosto(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $dia = self::dia(5);
        $balcao = $this->bloquear("{$dia}T08:10", "{$dia}T08:20", ['balcao_id' => (string) $this->balcoes[0]]);
        self::assertSame([1, 1, 2], [$this->capacidade($dia, '08:00'), $this->capacidade($dia, '08:15'), $this->capacidade($dia, '08:30')]);
        $this->bloqueios()->apagar($balcao, $this->global);
        self::assertSame(2, $this->capacidade($dia, '08:00'));

        $this->bloquear("{$dia}T09:00", "{$dia}T10:00", ['servico_id' => (string) $this->servico]);
        self::assertSame(['08:00', '08:15', '08:30', '08:45'], array_column($this->disponibilidade()->horas($this->posto, $this->servico, $dia), 'hora'));
        $this->bloquear(self::dia(6) . 'T00:00', self::dia(8) . 'T00:00');
        self::assertSame(['fechado', 'fechado', 'disponivel'], array_map(fn (int $n): string => $this->estado(self::dia($n))['estado'], [6, 7, 8]));
        self::assertCount(2, $this->bloqueios()->listar($this->global));
    }

    public function testBloqueiosInvalidos(): void
    {
        $dia = self::dia(5);
        $outro = $this->db->inserir('balcoes', ['posto_id' => $this->db->valor("SELECT id FROM postos WHERE codigo <> 'TST01' LIMIT 1"), 'numero' => '99']);
        foreach ([
            'fim' => ["{$dia}T10:00", "{$dia}T10:00", []],
            'inicio' => ["{$dia} 10:00", "{$dia}T11:00", []],
            'balcao_id' => ["{$dia}T10:00", "{$dia}T11:00", ['balcao_id' => (string) $outro]],
            'servico_id' => ["{$dia}T10:00", "{$dia}T11:00", ['servico_id' => '999999']],
            'posto_id' => ["{$dia}T10:00", "{$dia}T11:00", ['posto_id' => '999999']],
            'motivo' => ["{$dia}T10:00", "{$dia}T11:00", ['motivo' => ' ']],
        ] as $campo => [$inicio, $fim, $mais]) {
            try {
                $this->bloquear($inicio, $fim, $mais);
                self::fail("Devia ter falhado: {$campo}");
            } catch (ErroValidacao $erro) {
                self::assertSame([$campo], array_keys($erro->campos));
            }
        }
        $this->expectException(ErroValidacao::class);
        $this->bloquear('2020-01-01T10:00', '2020-01-01T11:00');
    }

    public function testRn05JanelaDeMarcacao(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        self::assertSame('fora_janela', $this->estado(self::dia(0))['estado']);
        self::assertSame('disponivel', $this->estado(self::dia(2))['estado']);
        self::assertSame('disponivel', $this->estado(self::dia(30))['estado']);
        self::assertSame('fora_janela', $this->estado(self::dia(31))['estado']);
        self::assertSame([], $this->disponibilidade()->horas($this->posto, $this->servico, self::dia(0)));

        App::contentor()->get(ParametroService::class)->guardar(['antecedencia_min_horas' => '96', 'antecedencia_max_dias' => '10'], $this->posto);
        self::assertSame(['fora_janela', 'disponivel', 'disponivel', 'fora_janela'],
            array_map(fn (int $n): string => $this->estado(self::dia($n))['estado'], [3, 5, 10, 11]));
        self::assertSame([], $this->disponibilidade()->horas($this->posto, $this->servico, self::dia(11)));
    }

    public function testRn01DiasDaSemanaComMarcacao(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $segunda = (new DateTimeImmutable('monday next week'))->modify('+7 days');
        $utente = $this->utente();
        $marcacao = $this->marcar($utente, $segunda->modify('+2 days')->format('Y-m-d'), '08:30');
        $estado = fn (int $n, ?int $quem = null): array => $this->estado($segunda->modify("{$n} days")->format('Y-m-d'), $quem ?? $utente);

        self::assertSame('disponivel', $estado(-1)['estado']);
        foreach ([0, 2, 6] as $n) {
            self::assertSame('limite_semanal', $estado($n)['estado']);
        }
        self::assertSame('08:30', $estado(0)['conflito']['hora']);
        self::assertSame('disponivel', $estado(7)['estado']);
        self::assertSame('disponivel', $estado(2, $this->utente(2))['estado']);

        // Uma reserva que já expirou não conta, mesmo antes de o cron a limpar.
        $this->db->executar("UPDATE marcacoes SET estado = 'RESERVADA', expira_em = NOW() - INTERVAL 1 MINUTE WHERE id = ?", [$marcacao]);
        self::assertSame('disponivel', $estado(0)['estado']);

        $this->db->executar("UPDATE marcacoes SET estado = 'CONFIRMADA' WHERE id = ?", [$marcacao]);
        $this->db->actualizar('servicos', $this->servico, ['limite_semanal' => 0, 'intervalo_min_dias' => 3]);
        self::assertSame(['disponivel', 'limite_semanal', 'limite_semanal', 'disponivel'], array_map(static fn (int $n): string => $estado($n)['estado'], [-1, 0, 4, 5]));
    }

    public function testDiaEsgotado(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $this->db->executar("UPDATE vagas SET ocupadas = capacidade WHERE posto_id = ? AND data = ? AND hora_inicio <> '09:00'", [$this->posto, self::dia(5)]);
        self::assertSame(2, $this->estado(self::dia(5))['livres']);
        $comLugar = array_filter($this->disponibilidade()->horas($this->posto, $this->servico, self::dia(5)), static fn (array $h): bool => $h['livres'] > 0);
        self::assertSame(['09:00'], array_column($comLugar, 'hora'));
        $this->db->executar('UPDATE vagas SET ocupadas = capacidade WHERE posto_id = ? AND data = ?', [$this->posto, self::dia(5)]);
        self::assertSame('esgotado', $this->estado(self::dia(5))['estado']);
    }

    public function testPostoDesactivadoNaoTemVagasNemCalendario(): void
    {
        $this->gerador()->actualizarPosto($this->posto);
        $this->postos()->definirActivo($this->posto, false, $this->global);
        self::assertSame(0, $this->contarVagas());
        $this->expectException(NaoEncontrado::class);
        $this->estado(self::dia(5));
    }

    /** @param array<string, mixed> $mais */
    private function bloquear(string $inicio, string $fim, array $mais = []): int
    {
        return $this->bloqueios()->criar($mais + ['posto_id' => (string) $this->posto, 'inicio' => $inicio, 'fim' => $fim, 'motivo' => 'Obras'], $this->global, $this->autor)['id'];
    }

    /** @return array<string, mixed> */
    private function estado(string $data, int $utente = 0): array
    {
        return array_column($this->disponibilidade()->dias($utente, $this->posto, $this->servico, substr($data, 0, 7))['dias'], null, 'data')[$data];
    }

    private function utente(int $n = 1): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => "99999999{$n}LA04{$n}",
            'data_nascimento' => '1990-01-01', 'email' => "u{$n}@siga.test", 'telemovel' => "92399999{$n}", 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01 00:00:00']);
    }

    private function capacidade(string $data, string $hora): int
    {
        return (int) $this->db->valor('SELECT capacidade FROM vagas WHERE posto_id = ? AND servico_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $this->servico, $data, $hora]);
    }

    private function contarVagas(): int
    {
        return (int) $this->db->valor('SELECT COUNT(*) FROM vagas WHERE posto_id = ?', [$this->posto]);
    }

    private function gerador(): GeradorVagas
    {
        return App::contentor()->get(GeradorVagas::class);
    }

    private function bloqueios(): BloqueioService
    {
        return App::contentor()->get(BloqueioService::class);
    }

    private function disponibilidade(): DisponibilidadeService
    {
        return App::contentor()->get(DisponibilidadeService::class);
    }

    private function postos(): PostoService
    {
        return App::contentor()->get(PostoService::class);
    }
}
