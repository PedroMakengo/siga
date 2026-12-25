<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Auth\Services\AnonimizacaoService;
use App\Modules\Auth\Services\ContaService;
use App\Modules\Auth\Services\DependenteService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Fila\Services\PainelService;
use App\Modules\Fila\Services\SenhaService;
use App\Modules\Marcacao\Services\AgendaService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Dados de saúde numa clínica (SDD 16 §16.4: RF-79 a RF-82, CA-C6). */
final class DadosDeSaudeTest extends CasoComBase
{
    use ConfiguraPosto;

    private const FILHO = ['nome_completo' => 'Nelo Cassule', 'data_nascimento' => '2020-03-04', 'parentesco' => 'FILHO', 'consente_saude' => 'on'];
    private const NOTA = 'Alérgica à penicilina';

    private int $teresa;
    private int $chaves = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto('saude');
        $this->db->executar('UPDATE servicos SET limite_semanal = 0 WHERE id = ?', [$this->servico]);
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $this->teresa = $this->utente('Teresa Cassule', 1);
    }

    /** RF-81 */
    public function testSemConsentimentoNaoSeMarca(): void
    {
        $id = $this->reservar('08:00');
        $this->invalido('consente_saude', fn () => $this->confirmar($id));
        self::assertSame('RESERVADA', $this->db->valor('SELECT estado FROM marcacoes WHERE id = ?', [$id]));
        $this->confirmar($id, consente: true);
        self::assertNotNull($this->db->valor('SELECT consentiu_saude_em FROM utentes WHERE id = ?', [$this->teresa]));

        // Já não volta a ser pedido, até ser retirado.
        $this->confirmar($this->reservar('08:15'));
        $this->recusa('TEM_MARCACOES', fn () => $this->contas()->retirarConsentimento($this->teresa));
        $this->db->executar("UPDATE marcacoes SET estado = 'CONCLUIDA' WHERE utente_id = ?", [$this->teresa]);
        $this->contas()->retirarConsentimento($this->teresa);
        $id = $this->reservar('08:30');
        $this->invalido('consente_saude', fn () => $this->confirmar($id));
        $this->invalido('consente_saude', fn () => $this->contas()->consentir($this->teresa, []));
        $this->contas()->consentir($this->teresa, ['consente_saude' => 'on']);
        $this->confirmar($id);
        self::assertSame(['conta.consentimento_dado', 'conta.consentimento_retirado', 'conta.consentimento_dado'], $this->auditoria('conta.consentimento%'));

        // Num serviço público nada disto é pedido.
        $this->tipo('publico');
        $this->db->executar('UPDATE utentes SET consentiu_saude_em = NULL');
        $this->confirmar($this->reservar('08:45'));
    }

    /** RF-82 */
    public function testMarcarParaUmFilho(): void
    {
        $this->contas()->consentir($this->teresa, ['consente_saude' => 'on']);
        $this->invalido('consente_saude', fn () => $this->dependentes()->criar($this->teresa, ['consente_saude' => ''] + self::FILHO));
        $this->invalido('data_nascimento', fn () => $this->dependentes()->criar($this->teresa, ['data_nascimento' => self::dia(1)] + self::FILHO));
        $this->invalido('numero_documento', fn () => $this->dependentes()->criar($this->teresa, self::FILHO + ['tipo_documento_id' => '1', 'numero_documento' => 'abc']));
        $nelo = $this->dependentes()->criar($this->teresa, self::FILHO);
        $this->invalido('nome_completo', fn () => $this->dependentes()->criar($this->teresa, self::FILHO));

        // Ninguém marca para o filho de outra pessoa.
        $outra = $this->utente('Outra Pessoa', 2);
        $this->contas()->consentir($outra, ['consente_saude' => 'on']);
        $id = $this->marcacoes()->reservar($outra, $this->vaga('09:00'));
        $this->invalido('dependente_id', fn () => $this->marcacoes()->confirmar($outra, $id, null, $this->chave(), $nelo));
        self::assertSame([], $this->dependentes()->lista($outra));
        $this->naoExiste(fn () => $this->dependentes()->remover($outra, $nelo));

        $id = $this->reservar('08:00');
        $this->confirmar($id, $nelo);
        $m = $this->db->linha('SELECT dependente_id, nome_snapshot, documento_snapshot FROM marcacoes WHERE id = ?', [$id]);
        self::assertSame([$nelo, 'Nelo Cassule', '000000001LA041'], [(int) $m['dependente_id'], $m['nome_snapshot'], $m['documento_snapshot']], 'sem documento, vale o da mãe');
        self::assertStringContainsString('para Nelo Cassule', (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE marcacao_id = ? AND canal = 'EMAIL'", [$id]));
        $sms = (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE marcacao_id = ? AND canal = 'SMS'", [$id]);
        self::assertStringNotContainsString('Nelo', $sms);
        self::assertSame('Teresa Cassule', $this->agenda()->detalhe($id, $this->funcionario('Recepcionista', ['agenda.ver', 'fila.checkin']))['responsavel']);

        // A idade é a do paciente, e não a de quem marca.
        $this->db->executar('UPDATE servicos SET idade_minima = 18 WHERE id = ?', [$this->servico]);
        $id = $this->reservar('08:15');
        $this->invalido('dependente_id', fn () => $this->confirmar($id, $nelo));
        $this->db->executar('UPDATE utentes SET data_nascimento = NULL WHERE id = ?', [$this->teresa]);
        $this->invalido('data_nascimento', fn () => $this->confirmar($id));
        $this->marcacoes()->confirmar($this->teresa, $id, null, $this->chave(), identificacao: ['data_nascimento' => '1990-01-01']);

        $this->recusa('TEM_MARCACOES', fn () => $this->dependentes()->remover($this->teresa, $nelo));
        $this->db->executar("UPDATE marcacoes SET estado = 'CONCLUIDA' WHERE utente_id = ?", [$this->teresa]);
        $this->dependentes()->remover($this->teresa, $nelo);
        self::assertSame([], $this->dependentes()->lista($this->teresa));
        self::assertNotFalse($this->db->valor('SELECT 1 FROM dependentes WHERE id = ?', [$nelo]), 'fica por causa da marcação');
        $semMarcacoes = $this->dependentes()->criar($this->teresa, self::FILHO);
        $this->dependentes()->actualizar($this->teresa, $semMarcacoes, ['nome_completo' => 'Manuel Cassule'] + self::FILHO);
        self::assertSame('Manuel Cassule', $this->dependentes()->lista($this->teresa)[0]['nome_completo']);
        $this->dependentes()->remover($this->teresa, $semMarcacoes);
        self::assertFalse($this->db->valor('SELECT 1 FROM dependentes WHERE id = ?', [$semMarcacoes]));
    }

    public function testExportarEEliminarIncluemAsPessoasACargo(): void
    {
        $nelo = $this->dependentes()->criar($this->teresa, self::FILHO + ['tipo_documento_id' => '1', 'numero_documento' => '009999999LA049']);
        $this->confirmar($this->reservar('08:00'), $nelo, true);
        $s = App::contentor()->get(AnonimizacaoService::class);
        $dados = $s->exportar($this->teresa);
        self::assertSame(['Nelo Cassule', 'Nelo Cassule'], [$dados['pessoas_a_cargo'][0]['nome_completo'], $dados['marcacoes'][0]['nome']]);
        self::assertNotNull($dados['consentimento_saude_em']);

        $this->db->executar("UPDATE marcacoes SET estado = 'CONCLUIDA' WHERE utente_id = ?", [$this->teresa]);
        $s->eliminar($this->teresa);
        foreach (['utentes', 'dependentes', 'marcacoes', 'notificacoes', 'auditoria'] as $tabela) {
            self::assertDoesNotMatchRegularExpression('/Nelo|009999999/', (string) json_encode($this->db->linhas("SELECT * FROM {$tabela}"), JSON_INVALID_UTF8_SUBSTITUTE), $tabela);
        }
    }

    /** RF-80 */
    public function testObservacoesSoParaARecepcaoEOMedico(): void
    {
        $id = $this->reservar('08:00');
        $this->confirmar($id, consente: true, nota: self::NOTA);
        $ana = $this->medico('ana');
        $rui = $this->medico('rui');
        $this->db->actualizar('marcacoes', $id, ['profissional_id' => $ana['medico']]);

        $recepcao = $this->funcionario('Recepcionista', ['agenda.ver', 'fila.checkin']);
        $central = ['ambito' => 'GLOBAL'] + $this->funcionario('Gestor central', ['agenda.ver', 'utentes.ver', 'fila.checkin']);
        $outroPosto = ['postos' => []] + $recepcao;

        // Na lista, no detalhe e nos relatórios o texto nunca vem.
        $f = $this->agenda()->filtros(['posto_id' => (string) $this->posto, 'data' => self::dia(3)], $recepcao);
        self::assertStringNotContainsString(self::NOTA, (string) json_encode($this->agenda()->dia($f, $recepcao)->linhas, JSON_UNESCAPED_UNICODE));
        $detalhe = fn (array $quem): array => array_values(array_intersect_key($this->agenda()->detalhe($id, $quem), ['observacoes' => 1, 'observacoes_reservadas' => 1]));
        self::assertSame([null, 'ver'], $detalhe($recepcao));
        self::assertSame([null, 'ver'], $detalhe($ana));
        self::assertSame([null, 'vedadas'], $detalhe($central));

        self::assertSame(self::NOTA, $this->agenda()->observacoes($id, $recepcao));
        self::assertSame(self::NOTA, $this->agenda()->observacoes($id, $ana));
        $this->recusa('SEM_PERMISSAO', fn () => $this->agenda()->observacoes($id, $central));
        $this->naoExiste(fn () => $this->agenda()->observacoes($id, $rui));
        $this->naoExiste(fn () => $this->agenda()->observacoes($id, $outroPosto));
        self::assertCount(2, $this->auditoria('marcacao.observacoes_vistas'), 'só quem as abriu');

        // Num serviço público continua como era.
        $this->tipo('publico');
        $f = $this->agenda()->filtros(['posto_id' => (string) $this->posto, 'data' => self::dia(3)], $recepcao);
        self::assertSame([self::NOTA, null], $detalhe($central));
        self::assertSame(self::NOTA, $this->agenda()->dia($f, $recepcao)->linhas[0]['observacoes']);
    }

    /** RF-79, RF-80 e CA-C6 no dia da consulta. */
    public function testNoDiaNadaDizQuemEOuOQueVaiFazer(): void
    {
        $id = $this->reservar('08:00');
        $this->confirmar($id, consente: true, nota: self::NOTA);
        $quem = $this->funcionario('Atendente', ['agenda.ver', 'fila.atender']);
        $senha = $this->db->inserir('senhas', ['marcacao_id' => $id, 'posto_id' => $this->posto, 'servico_id' => $this->servico, 'balcao_id' => $this->balcoes[0], 'funcionario_id' => $quem['id'], 'data' => date('Y-m-d'), 'numero' => 'Z001',
            'sequencia' => 1, 'token' => str_repeat('a', 32), 'tipo' => 'MARCACAO', 'estado' => 'CHAMADA', 'n_chamadas' => 1, 'chamada_em' => date('Y-m-d H:i:s'), 'ultima_chamada_em' => date('Y-m-d H:i:s'), 'emitida_em' => date('Y-m-d H:i:s'), 'ordem_em' => date('Y-m-d H:i:s')]);
        $this->db->inserir('sessoes_balcao', ['funcionario_id' => $quem['id'], 'balcao_id' => $this->balcoes[0], 'inicio' => date('Y-m-d H:i:s')]);

        // Sem médico na marcação, quem a está a atender pode ler as observações. Depois de acabar, já não.
        $actual = App::contentor()->get(BalcaoService::class)->estado($quem['id'])['actual'];
        self::assertSame([null, $id], [$actual['observacoes'], $actual['observacoes_de']]);
        self::assertSame(self::NOTA, $this->agenda()->observacoes($id, $quem));
        $this->db->actualizar('senhas', $senha, ['estado' => 'CONCLUIDA']);
        $this->recusa('SEM_PERMISSAO', fn () => $this->agenda()->observacoes($id, $quem));

        $codigo = (string) $this->db->valor('SELECT codigo FROM marcacoes WHERE id = ?', [$id]);
        $consultar = fn (Ambito $a): array => App::contentor()->get(SenhaService::class)->consultar(['codigo' => $codigo, 'posto_id' => (string) $this->posto], $a);
        $lida = $consultar(Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto]]));
        self::assertSame([null, $id], [$lida['observacoes'], $lida['observacoes_de']]);
        self::assertNull($consultar(Ambito::de(['ambito' => 'GLOBAL']))['observacoes_de']);

        $this->db->actualizar('senhas', $senha, ['estado' => 'CHAMADA']);
        $publicos = [App::contentor()->get(PainelService::class)->estado($this->db->linha('SELECT * FROM postos WHERE id = ?', [$this->posto]) ?? []), App::contentor()->get(PainelService::class)->acompanhar(str_repeat('a', 32))];
        $texto = (string) json_encode($publicos, JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Z001', $texto);
        self::assertDoesNotMatchRegularExpression('/Teresa|Serviço de teste|penicilina/', $texto);
    }

    private function tipo(string $tipo): void
    {
        $this->db->actualizar('postos', $this->posto, ['tipo' => $tipo]);
    }

    private function utente(string $nome, int $n): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => $nome, 'tipo_documento_id' => 1, 'numero_documento' => sprintf('%09dLA041', $n), 'data_nascimento' => '1990-01-01', 'email' => "s{$n}@siga.test",
            'telemovel' => sprintf('9238%05d', $n), 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
    }

    /** @param list<string> $permissoes @return array<string, mixed> */
    private function funcionario(string $perfil, array $permissoes, string $nome = 'x'): array
    {
        $id = $this->db->inserir('funcionarios', ['nome' => $perfil, 'email' => "{$nome}" . bin2hex(random_bytes(3)) . '@siga.test', 'senha_hash' => 'x', 'perfil_id' => $this->db->valor('SELECT id FROM perfis WHERE nome = ?', [$perfil])]);

        return ['id' => $id, 'ambito' => 'POSTO', 'postos' => [$this->posto], 'permissoes' => $permissoes];
    }

    /** @return array<string, mixed> a conta, com o número da ficha em `medico` */
    private function medico(string $nome): array
    {
        $conta = $this->funcionario('Atendente', ['agenda.ver', 'fila.atender'], $nome);

        return $conta + ['medico' => $this->db->inserir('profissionais', ['nome' => "Dr. {$nome}", 'funcionario_id' => $conta['id']])];
    }

    private function vaga(string $hora): int
    {
        return (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $this->servico, self::dia(3), $hora]);
    }

    private function reservar(string $hora): int
    {
        return $this->marcacoes()->reservar($this->teresa, $this->vaga($hora));
    }

    private function confirmar(int $id, ?int $dependente = null, bool $consente = false, ?string $nota = null): void
    {
        $this->marcacoes()->confirmar($this->teresa, $id, $nota, $this->chave(), $dependente, $consente);
    }

    private function chave(): string
    {
        return sprintf('aaaaaaaa-0000-4000-9000-%012d', ++$this->chaves);
    }

    /** @return list<string> */
    private function auditoria(string $como): array
    {
        return array_column($this->db->linhas('SELECT accao FROM auditoria WHERE accao LIKE ? ORDER BY id', [$como]), 'accao');
    }

    private function invalido(string $campo, callable $accao): void
    {
        try {
            $accao();
        } catch (ErroValidacao $erro) {
            self::assertArrayHasKey($campo, $erro->campos);

            return;
        }
        self::fail("Devia recusar {$campo}.");
    }

    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $accao();
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);

            return;
        }
        self::fail("Devia dar {$codigo}.");
    }

    private function naoExiste(callable $accao): void
    {
        try {
            $accao();
        } catch (NaoEncontrado) {
            $this->addToAssertionCount(1);

            return;
        }
        self::fail('Devia dizer que não existe.');
    }

    private function marcacoes(): MarcacaoService
    {
        return App::contentor()->get(MarcacaoService::class);
    }

    private function agenda(): AgendaService
    {
        return App::contentor()->get(AgendaService::class);
    }

    private function contas(): ContaService
    {
        return App::contentor()->get(ContaService::class);
    }

    private function dependentes(): DependenteService
    {
        return App::contentor()->get(DependenteService::class);
    }
}
