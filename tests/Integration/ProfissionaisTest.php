<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Admin\Services\ProfissionalService;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Fila\Services\SenhaService;
use App\Modules\Marcacao\Services\AgendaService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\MetricasService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Fotografia;
use DateTimeImmutable;
use DateTimeZone;

/** Médicos e marcação por médico (SDD 16 §16.3: RF-72 a RF-77, RN-23 a RN-25). */
final class ProfissionaisTest extends CasoComBase
{
    use ConfiguraPosto;

    private Ambito $global;
    private int $exame; // segundo serviço com médico, de 30 minutos
    private int $ana;
    private int $rui;
    private int $utentes = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto('saude');
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->exame = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]), 'codigo' => 'SRV-E', 'letra_senha' => 'Y',
            'nome' => 'Exame de teste', 'duracao_min' => 30, 'limite_semanal' => 0]);
        $this->db->executar('UPDATE servicos SET com_profissional = 1, limite_semanal = 0 WHERE id IN (?, ?)', [$this->servico, $this->exame]);
        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $this->exame, 'quota_walkin_pct' => 0]);
        $this->db->inserir('balcao_servicos', ['balcao_id' => $this->balcoes[0], 'servico_id' => $this->exame]);
        $this->ana = $this->medico('Ana Kiala', [$this->servico, $this->exame], '08:00', '10:00');
        $this->rui = $this->medico('Rui Bento', [$this->servico], '08:30', '09:30');
        $this->gerador()->actualizarPosto($this->posto);
    }

    public function testCadaMedicoTemAsSuasVagasDentroDoHorario(): void
    {
        self::assertSame(['08:00', '09:45', 8], $this->grelha($this->servico, $this->ana));
        self::assertSame(['08:30', '09:15', 4], $this->grelha($this->servico, $this->rui));
        self::assertSame(['08:00', '09:30', 4], $this->grelha($this->exame, $this->ana));
        self::assertNull($this->grelha($this->servico, 0), 'sem médico não há vagas');
        self::assertSame(1, (int) $this->db->valor('SELECT MAX(capacidade) FROM vagas WHERE posto_id = ?', [$this->posto]), 'um paciente de cada vez, mesmo com dois consultórios');

        // Fora do horário da clínica não atende, mesmo que o horário dele o diga.
        $this->db->executar("UPDATE horarios_posto SET hora_inicio = '09:00' WHERE posto_id = ?", [$this->posto]);
        $this->gerador()->actualizarPosto($this->posto);
        self::assertSame(['09:00', '09:45', 4], $this->grelha($this->servico, $this->ana));

        // Correr outra vez não muda nada.
        self::assertSame([0, 0, 0], array_values(array_intersect_key($this->gerador()->actualizarPosto($this->posto), ['criadas' => 1, 'alteradas' => 1, 'retiradas' => 1])));
    }

    public function testTectoDiarioRepartidoPelosMedicos(): void
    {
        $this->db->executar('UPDATE posto_servicos SET capacidade_max_dia = 5 WHERE posto_id = ? AND servico_id = ?', [$this->posto, $this->servico]);
        $this->gerador()->actualizarPosto($this->posto);
        self::assertSame(3, $this->grelha($this->servico, $this->ana)[2]);
        self::assertSame(2, $this->grelha($this->servico, $this->rui)[2]);
    }

    /** RN-23: outro serviço à mesma hora, ou a meio, é o mesmo médico ocupado. */
    public function testMedicoNaoTemDoisPacientesAoMesmoTempo(): void
    {
        $primeira = $this->marcado($this->vaga($this->servico, $this->ana, '08:15'));
        foreach (['08:00' => 0, '08:30' => 1] as $hora => $livres) {
            self::assertSame($livres, $this->horas($this->exame, $this->ana)[$hora]['livres'], $hora);
        }
        $this->recusa('VAGA_ESGOTADA', fn () => $this->marcado($this->vaga($this->exame, $this->ana, '08:00')));
        $this->marcado($this->vaga($this->exame, $this->ana, '08:30'));
        $this->recusa('VAGA_ESGOTADA', fn () => $this->marcado($this->vaga($this->servico, $this->ana, '08:45')));
        $this->marcado($this->vaga($this->servico, $this->rui, '08:45'));

        // Uma reserva por confirmar também o ocupa, e deixa de ocupar quando acaba.
        $reserva = $this->marcacoes()->reservar($this->utente(), $this->vaga($this->servico, $this->ana, '09:30'));
        self::assertSame(0, $this->horas($this->exame, $this->ana)['09:30']['livres']);
        $this->db->executar('UPDATE marcacoes SET expira_em = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$reserva]);
        self::assertSame(1, $this->horas($this->exame, $this->ana)['09:30']['livres']);
        $this->marcado($this->vaga($this->exame, $this->ana, '09:30'));

        // Cancelar liberta a hora em todos os serviços.
        $this->marcacoes()->cancelar((int) $this->db->valor('SELECT utente_id FROM marcacoes WHERE id = ?', [$primeira]), $primeira, null);
        self::assertSame(1, $this->horas($this->exame, $this->ana)['08:00']['livres']);
    }

    /** RN-24 */
    public function testPrimeiroDisponivelEOQueTemMenosMarcacoes(): void
    {
        self::assertSame(['08:00', '08:15', '08:30', '08:45', '09:00', '09:15', '09:30', '09:45'], array_keys($this->horas($this->servico)));
        self::assertSame([2, 'Dr.ª Ana Kiala'], [$this->horas($this->servico)['08:30']['livres'], $this->horas($this->servico)['08:30']['medico']], 'empate: o que foi criado primeiro');
        $this->marcado($this->vaga($this->servico, $this->ana, '08:00'));
        self::assertSame('Dr. Rui Bento', $this->horas($this->servico)['08:30']['medico']);

        // Mostrou o Rui, mas entretanto ele ficou ocupado: fica com a Ana.
        $mostrada = $this->horas($this->servico)['09:00']['vaga_id'];
        $this->marcado($mostrada);
        $id = $this->marcacoes()->reservar($this->utente(), $mostrada, true);
        self::assertSame($this->ana, $this->medicoDe($id));
        $this->recusa('VAGA_ESGOTADA', fn () => $this->marcacoes()->reservar($this->utente(), $mostrada, true));
        self::assertSame([0, 1], [$this->horas($this->servico)['09:00']['livres'], $this->horas($this->servico, $this->rui)['09:15']['livres']]);
    }

    /** RN-25 */
    public function testSoAClinicaMudaDeMedico(): void
    {
        $id = $this->marcado($this->vaga($this->servico, $this->ana, '08:30'));
        $utente = (int) $this->db->valor('SELECT utente_id FROM marcacoes WHERE id = ?', [$id]);
        $this->recusa('OUTRO_MEDICO', fn () => $this->marcacoes()->reagendar($utente, $id, $this->vaga($this->servico, $this->rui, '09:00')));
        $this->marcacoes()->reagendar($utente, $id, $this->vaga($this->servico, $this->ana, '09:00'));
        self::assertSame($this->ana, $this->medicoDe($id));

        $this->db->executar('DELETE FROM notificacoes');
        $this->marcacoes()->reagendarNoPosto($utente, $id, $this->vaga($this->servico, $this->rui, '09:00'));
        self::assertSame($this->rui, $this->medicoDe($id));
        self::assertStringContainsString('Dr. Rui Bento', implode(' ', array_column($this->db->linhas("SELECT corpo FROM notificacoes WHERE canal = 'EMAIL'"), 'corpo')));
        self::assertSame(1, $this->horas($this->servico, $this->ana)['09:00']['livres'], 'a hora da Ana ficou livre');
    }

    /** CA-C4 */
    public function testFeriasDeUmMedico(): void
    {
        $dela = $this->marcado($this->vaga($this->servico, $this->ana, '08:30'));
        $dele = $this->marcado($this->vaga($this->servico, $this->rui, '09:00'));
        $dados = ['posto_id' => (string) $this->posto, 'profissional_id' => (string) $this->ana, 'inicio' => self::dia(3) . 'T00:00', 'fim' => self::dia(3) . 'T23:00', 'motivo' => 'Férias'];
        $bloqueios = App::contentor()->get(BloqueioService::class);

        $afectadas = $bloqueios->impacto($dados, $this->global, $this->autor());
        self::assertCount(1, $afectadas);
        self::assertSame(self::dia(3) . ' 08:30', "{$afectadas[0]['destino']['data']} {$afectadas[0]['destino']['hora']}", 'à mesma hora há outro médico');
        $bloqueios->criar($dados + ['accao_marcacoes' => 'MOVER'], $this->global, $this->autor());

        self::assertSame([], $this->horas($this->servico, $this->ana));
        self::assertNotSame([], $this->horas($this->servico, $this->rui));
        self::assertSame([$this->rui, $this->rui], [$this->medicoDe($dela), $this->medicoDe($dele)]);
        self::assertNotSame([], $this->horas($this->servico, $this->ana, 4), 'no dia seguinte já atende');

        $this->db->executar('DELETE FROM horarios_profissional WHERE profissional_id = ?', [$this->rui]);
        $this->invalido('profissional_id', fn () => $bloqueios->criar(['profissional_id' => (string) $this->rui] + $dados, $this->global, $this->autor()));
    }

    /** CA-C5 */
    public function testMedicoSoChamaOsSeusPacientes(): void
    {
        // Para o teste não depender da hora a que corre, o posto fica num fuso onde agora é meio-dia.
        $diferenca = 12 - (int) gmdate('G');
        $fuso = new DateTimeZone($diferenca === 0 ? 'Etc/GMT' : sprintf('Etc/GMT%+d', -$diferenca));
        $this->db->actualizar('postos', $this->posto, ['fuso_horario' => $fuso->getName()]);
        $contas = [];
        foreach (['ana' => $this->ana, 'rosa' => null] as $nome => $medico) {
            $contas[$nome] = $this->conta($nome);
            if ($medico !== null) {
                $this->db->executar('UPDATE profissionais SET funcionario_id = ? WHERE id = ?', [$contas[$nome], $medico]);
            }
            $this->balcao()->abrir(['balcao_id' => $this->balcoes[count($contas) - 1]], $contas[$nome], $this->global);
        }
        $analises = $this->db->inserir('servicos', ['categoria_id' => $this->db->valor('SELECT categoria_id FROM servicos WHERE id = ?', [$this->servico]), 'codigo' => 'SRV-A', 'letra_senha' => 'X', 'nome' => 'Análises', 'duracao_min' => 15]);
        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $analises]);
        foreach ($this->balcoes as $balcao) {
            $this->db->inserir('balcao_servicos', ['balcao_id' => $balcao, 'servico_id' => $analises]);
        }
        $daAna = $this->senha($this->servico, $this->ana, $fuso, 1);
        $doRui = $this->senha($this->servico, $this->rui, $fuso, 2);
        $semMedico = $this->senha($this->servico, null, $fuso, 3);
        $analise = $this->senha($analises, null, $fuso, 4);

        $fila = fn (string $quem): array => array_column($this->balcao()->estado($contas[$quem])['fila'], 'id');
        self::assertSame([$daAna, $semMedico], $fila('ana'), 'os seus e os sem médico das consultas que faz');
        self::assertSame([$doRui, $semMedico, $analise], $fila('rosa'), 'o Rui não tem conta: alguém chama por ele');
        self::assertCount(4, App::contentor()->get(SenhaService::class)->recepcao($this->posto, $this->global)['espera'], 'a recepção vê todos');

        self::assertNotContains('Análises', $this->balcao()->estado($contas['ana'])['sessao']['servicos'], 'o ecrã não promete o que ela não chama');
        self::assertContains('Análises', $this->balcao()->estado($contas['rosa'])['sessao']['servicos']);
        self::assertSame(1, App::contentor()->get(FilaRepository::class)->balcoesAbertos($this->posto, $analises), 'a Ana não conta para a espera das análises');

        $this->balcao()->chamarProxima($contas['ana']);
        self::assertSame($daAna, $this->balcao()->estado($contas['ana'])['actual']['id']);

        // RF-75: na agenda, só os seus.
        $hoje = (new DateTimeImmutable('now', $fuso))->format('Y-m-d');
        $eu = ['id' => $contas['ana'], 'ambito' => 'POSTO', 'postos' => [$this->posto], 'permissoes' => ['agenda.ver', 'fila.atender']];
        $agenda = App::contentor()->get(AgendaService::class);
        $f = $agenda->filtros(['posto_id' => (string) $this->posto, 'data' => $hoje], $eu);
        self::assertSame(['Dr.ª Ana Kiala'], array_column($agenda->dia($f, $eu)->linhas, 'medico'));
        self::assertSame([], $agenda->medicos($this->posto, $eu), 'não tem o que escolher');
        $alheia = (int) $this->db->valor('SELECT marcacao_id FROM senhas WHERE id = ?', [$doRui]);
        try {
            $agenda->obter($alheia, $eu);
            self::fail('Não devia ver a marcação de outro médico.');
        } catch (NaoEncontrado) {
        }
        $tudo = ['permissoes' => ['agenda.ver', 'marcacoes.cancelar']] + $eu;
        self::assertCount(2, $agenda->medicos($this->posto, $tudo));
        $f = $agenda->filtros(['posto_id' => (string) $this->posto, 'data' => self::dia(3)], $tudo);
        self::assertSame(['ocupadas' => 0, 'lugares' => 6], $agenda->semana($f, $tudo)['horas'][8][self::dia(3)], 'os dois serviços da Ana são o mesmo tempo dela');
        $f = $agenda->filtros(['posto_id' => (string) $this->posto, 'data' => $hoje, 'medico_id' => (string) $this->rui], $tudo);
        self::assertSame(['Dr. Rui Bento'], array_column($agenda->dia($f, $tudo)->linhas, 'medico'));
    }

    /** RF-77 */
    public function testMetricasPorMedico(): void
    {
        $this->marcado($this->vaga($this->servico, $this->ana, '08:00'));
        $faltou = $this->marcado($this->vaga($this->exame, $this->ana, '09:00'));
        $this->db->executar("UPDATE marcacoes SET estado = 'FALTOU' WHERE id = ?", [$faltou]);
        $linhas = array_column(App::contentor()->get(MetricasService::class)->medicos(Filtro::ler(['de' => self::dia(3), 'ate' => self::dia(3), 'posto_id' => (string) $this->posto], $this->global)), null, 'id');
        self::assertEquals([2, 0, 100], [$linhas[$this->ana]['marcacoes'], $linhas[$this->ana]['atendidos'], $linhas[$this->ana]['faltas']]);
        // 45 minutos em duas horas: dois serviços às mesmas horas não são o dobro do tempo.
        self::assertEqualsWithDelta(37.5, $linhas[$this->ana]['ocupacao'], 0.1);
        self::assertEqualsWithDelta(0, $linhas[$this->rui]['ocupacao'], 0.1);
    }

    public function testHorarioDentroDaClinicaESemDoisSitios(): void
    {
        $medicos = $this->servicoMedicos();
        $semana = static fn (string $de, string $ate): array => ['horario' => [1 => [['inicio' => $de, 'fim' => $ate]]]];
        $this->invalido('horario.1', fn () => $medicos->definirHorario($this->ana, $this->posto, $semana('07:00', '09:00'), $this->global));

        $outra = $this->db->inserir('postos', ['entidade_id' => $this->db->valor('SELECT entidade_id FROM postos WHERE id = ?', [$this->posto]), 'codigo' => 'TST02', 'nome' => 'Outra', 'tipo' => 'saude', 'provincia' => 'Luanda', 'municipio' => 'Kilamba', 'morada' => 'Rua 2']);
        $this->db->inserir('horarios_posto', ['posto_id' => $outra, 'dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fim' => '18:00']);
        $this->invalido('horario.1', fn () => $medicos->definirHorario($this->ana, $outra, $semana('09:00', '11:00'), $this->global));
        $medicos->definirHorario($this->ana, $outra, $semana('10:00', '12:00'), $this->global);
        self::assertSame([['10:00', '12:00']], $medicos->horario($this->ana, $outra)[1]);

        // Quem só gere uma das clínicas muda o horário na sua, e mais nada.
        $gestor = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto]]);
        self::assertFalse($medicos->obter($this->ana, $gestor)['pode_gerir']);
        $this->recusa('SEM_PERMISSAO', fn () => $medicos->definirActivo($this->ana, false, $gestor));
        $medicos->definirHorario($this->ana, $this->posto, $semana('08:00', '09:00'), $gestor);
        self::assertSame(4, (int) $this->db->valor('SELECT COUNT(*) FROM vagas WHERE profissional_id = ? AND servico_id = ? AND bloqueada = 0 AND data = ?',
            [$this->ana, $this->servico, (new DateTimeImmutable('monday next week'))->format('Y-m-d')]));
        $de_fora = Ambito::de(['ambito' => 'POSTO', 'postos' => [$outra]]);
        $this->expectException(NaoEncontrado::class);
        $medicos->obter($this->rui, $de_fora);
    }

    public function testCriarAlterarEDesactivar(): void
    {
        $medicos = $this->servicoMedicos();
        $conta = $this->conta('nova');
        $dados = ['nome' => 'Dr.ª Nova', 'especialidade' => 'Pediatria', 'numero_ordem' => '1234', 'funcionario_id' => (string) $conta, 'servicos' => [(string) $this->servico]];
        $this->invalido('servicos', fn () => $medicos->criar(['servicos' => []] + $dados, $this->global));
        $this->invalido('fotografia', fn () => $medicos->criar($dados + ['fotografia' => 'data:image/jpeg;base64,' . base64_encode('<?php')], $this->global));

        $imagem = imagecreatetruecolor(300, 400);
        ob_start();
        imagepng($imagem);
        $id = $medicos->criar($dados + ['fotografia' => 'data:image/png;base64,' . base64_encode((string) ob_get_clean())], $this->global);
        $foto = $medicos->obter($id, $this->global)['fotografia'];
        try {
            self::assertSame([320, 320, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring((string) Fotografia::ler($foto)), 0, 3));
            $this->invalido('numero_ordem', fn () => $medicos->criar(['funcionario_id' => ''] + $dados, $this->global));
            $this->invalido('funcionario_id', fn () => $medicos->criar(['numero_ordem' => ''] + $dados, $this->global));
        } finally {
            $medicos->actualizar($id, $dados + ['fotografia' => 'retirar'], $this->global);
        }
        self::assertNull(Fotografia::ler($foto), 'a fotografia antiga não fica para trás');

        $this->marcado($this->vaga($this->servico, $this->rui, '09:00'));
        $this->recusa('TEM_MARCACOES', fn () => $medicos->definirActivo($this->rui, false, $this->global));
        $medicos->definirActivo($this->ana, false, $this->global);
        self::assertSame([$this->rui], array_column(App::contentor()->get(DisponibilidadeService::class)->medicos($this->posto, $this->servico), 'id'));
        self::assertSame([], $this->horas($this->exame));
    }

    /** @param list<int> $servicos */
    private function medico(string $nome, array $servicos, string $de, string $ate): int
    {
        $id = $this->db->inserir('profissionais', ['nome' => ($nome === 'Ana Kiala' ? 'Dr.ª ' : 'Dr. ') . $nome]);
        foreach ($servicos as $servico) {
            $this->db->inserir('profissional_servicos', ['profissional_id' => $id, 'servico_id' => $servico]);
        }
        foreach (range(1, 7) as $dia) {
            $this->db->inserir('horarios_profissional', ['profissional_id' => $id, 'posto_id' => $this->posto, 'dia_semana' => $dia, 'hora_inicio' => $de, 'hora_fim' => $ate]);
        }

        return $id;
    }

    /** @return array{string, string, int}|null primeira hora, última e quantas */
    private function grelha(int $servico, int $medico): ?array
    {
        $l = $this->db->linha("SELECT TIME_FORMAT(MIN(hora_inicio), '%H:%i') AS a, TIME_FORMAT(MAX(hora_inicio), '%H:%i') AS b, COUNT(*) AS n FROM vagas WHERE posto_id = ? AND servico_id = ? AND profissional_id = ? AND data = ? AND bloqueada = 0",
            [$this->posto, $servico, $medico, self::dia(3)]);

        return (int) $l['n'] === 0 ? null : [$l['a'], $l['b'], (int) $l['n']];
    }

    private function vaga(int $servico, int $medico, string $hora): int
    {
        return (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND profissional_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $servico, $medico, self::dia(3), $hora]);
    }

    /** @return array<string, array<string, mixed>> por hora */
    private function horas(int $servico, ?int $medico = null, int $dia = 3): array
    {
        return array_column(App::contentor()->get(DisponibilidadeService::class)->horas($this->posto, $servico, self::dia($dia), $medico), null, 'hora');
    }

    private function marcado(int $vaga): int
    {
        $utente = $this->utente();
        $id = $this->marcacoes()->reservar($utente, $vaga);
        $this->marcacoes()->confirmar($utente, $id, null, sprintf('aaaaaaaa-0000-4000-9000-%012d', $id));

        return $id;
    }

    private function utente(): int
    {
        $n = ++$this->utentes;

        return $this->db->inserir('utentes', ['nome_completo' => "Utente {$n}", 'tipo_documento_id' => 1, 'numero_documento' => sprintf('%09dLA042', $n), 'data_nascimento' => '1990-01-01', 'consentiu_saude_em' => '2026-01-01', 'email' => "p{$n}@siga.test",
            'telemovel' => sprintf('9239%05d', $n), 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
    }

    private function conta(string $nome): int
    {
        return $this->db->inserir('funcionarios', ['nome' => $nome, 'email' => "{$nome}@medicos.test", 'senha_hash' => 'x', 'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Atendente'")]);
    }

    private function autor(): int
    {
        return (int) ($this->db->valor("SELECT id FROM funcionarios WHERE email = 'autor@medicos.test'") ?: $this->conta('autor'));
    }

    /** Uma marcação de hoje que já fez check-in. */
    private function senha(int $servico, ?int $medico, DateTimeZone $fuso, int $n): int
    {
        $agora = new DateTimeImmutable('now', $fuso);
        $marcacao = null;
        if ($medico !== null) {
            $vaga = $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $servico, 'profissional_id' => $medico, 'data' => $agora->format('Y-m-d'), 'hora_inicio' => "12:0{$n}", 'hora_fim' => '12:30', 'capacidade' => 1, 'ocupadas' => 1]);
            $marcacao = $this->db->inserir('marcacoes', ['codigo' => "T-{$n}", 'utente_id' => $this->utente(), 'posto_id' => $this->posto, 'servico_id' => $servico, 'profissional_id' => $medico, 'vaga_id' => $vaga,
                'data' => $agora->format('Y-m-d'), 'hora' => "12:0{$n}", 'ano_semana' => 202601, 'estado' => 'EM_FILA', 'nome_snapshot' => 'Teste', 'documento_snapshot' => 'x']);
        }

        return $this->db->inserir('senhas', ['numero' => "S{$n}", 'sequencia' => $n, 'posto_id' => $this->posto, 'servico_id' => $servico, 'marcacao_id' => $marcacao, 'tipo' => 'MARCACAO', 'data' => $agora->format('Y-m-d'),
            'estado' => 'EM_ESPERA', 'token' => str_repeat((string) $n, 32), 'ordem_em' => date('Y-m-d H:i:s', time() - 100 + $n), 'emitida_em' => date('Y-m-d H:i:s', time() - 100 + $n)]);
    }

    private function medicoDe(int $marcacao): int
    {
        return (int) $this->db->valor('SELECT profissional_id FROM marcacoes WHERE id = ?', [$marcacao]);
    }

    private function gerador(): GeradorVagas
    {
        return App::contentor()->get(GeradorVagas::class);
    }

    private function marcacoes(): MarcacaoService
    {
        return App::contentor()->get(MarcacaoService::class);
    }

    private function balcao(): BalcaoService
    {
        return App::contentor()->get(BalcaoService::class);
    }

    private function servicoMedicos(): ProfissionalService
    {
        return App::contentor()->get(ProfissionalService::class);
    }

    /** @param callable(): mixed $accao */
    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $this->db->simular($accao);
            self::fail("Devia dar {$codigo}.");
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);
        }
    }

    /** @param callable(): mixed $accao */
    private function invalido(string $campo, callable $accao): void
    {
        try {
            $this->db->simular($accao);
            self::fail("Devia recusar {$campo}.");
        } catch (ErroValidacao $erro) {
            self::assertArrayHasKey($campo, $erro->campos);
        }
    }
}
