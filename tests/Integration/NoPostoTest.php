<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Contexto;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Auth\Services\ContaService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Marcacao\Services\MarcacaoNoPostoService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Marcação feita por um funcionário em nome de um utente (RF-62). */
final class NoPostoTest extends CasoComBase
{
    use ConfiguraPosto;

    private const PESSOA = ['nome_completo' => 'Teresa Cassule', 'tipo_documento_id' => '1', 'numero_documento' => '004455667 la041', 'data_nascimento' => '1950-03-02',
        'telemovel' => '923 445 566', 'email' => '', 'aceita_termos' => 'on'];
    /** @var array<string, mixed> */
    private array $actor;
    private string $segunda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $id = $this->db->inserir('funcionarios', ['nome' => 'Marta', 'email' => 'm@siga.test', 'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Recepcionista'"), 'senha_hash' => 'x']);
        $this->actor = ['id' => $id, 'ambito' => 'POSTO', 'postos' => [$this->posto], 'permissoes' => ['agenda.ver', 'marcacoes.criar_por_utente', 'fila.checkin']];
        App::contentor()->get(Contexto::class)->actor('FUNCIONARIO', $id);
        $this->segunda = date('Y-m-d', (int) strtotime('monday next week +7 days'));
    }

    protected function tearDown(): void
    {
        App::contentor()->get(Contexto::class)->actorTipo = 'SISTEMA';
        App::contentor()->get(Contexto::class)->actorId = null;
        parent::tearDown();
    }

    public function testCriarContaSemEmailEMarcar(): void
    {
        self::assertNull($this->novas()->identificar(self::PESSOA, $this->actor));
        $ref = $this->novas()->criarConta(self::PESSOA, $this->actor);
        self::assertSame($ref, $this->novas()->identificar(['tipo_documento_id' => 1, 'numero_documento' => '004455667LA041'], $this->actor));
        self::assertNull($this->novas()->utente($ref, $this->actor)['email']);
        self::assertSame([], $this->avisos(), 'sem email não há convite');

        $id = $this->marcar1($ref, $this->segunda, '08:00', self::chave(1), 'TELEFONE');
        $m = $this->db->linha('SELECT estado, origem, criado_por_funcionario_id, nome_snapshot, documento_snapshot, ordem_semanal, confirmada_em, observacoes FROM marcacoes WHERE id = ?', [$id]);
        self::assertSame(['CONFIRMADA', 'TELEFONE', $this->actor['id'], 'Teresa Cassule', '004455667LA041', 1, 'Cadeira de rodas'],
            [$m['estado'], $m['origem'], (int) $m['criado_por_funcionario_id'], $m['nome_snapshot'], $m['documento_snapshot'], (int) $m['ordem_semanal'], $m['observacoes']]);
        self::assertNotNull($m['confirmada_em']);
        self::assertSame(1, $this->ocupadas($this->segunda, '08:00'));
        self::assertSame(['marcacao_confirmada:SMS'], $this->avisos());
        self::assertStringNotContainsString('/conta/marcacoes/', (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE canal = 'SMS'"), 'não pode entrar no portal');
        self::assertSame(['conta.criada_no_posto', 'utente.identificado', 'marcacao.feita_no_posto'], array_column($this->db->linhas('SELECT accao FROM auditoria WHERE actor_id = ? ORDER BY id', [$this->actor['id']]), 'accao'));

        // Os outros avisos também não falham sem email.
        App::contentor()->get(MarcacaoService::class)->cancelarNoPosto($id, 'POSTO', 'Falta de energia');
        self::assertSame(['marcacao_confirmada:SMS', 'marcacao_cancelada_posto:SMS'], $this->avisos());
    }

    /** T-15 */
    public function testARegraSemanalEAJanelaValemNoPosto(): void
    {
        $ref = $this->novas()->criarConta(self::PESSOA, $this->actor);
        $primeira = $this->marcar1($ref, $this->segunda, '08:00', self::chave(1));
        $terca = date('Y-m-d', (int) strtotime("{$this->segunda} +1 day"));
        $this->recusa('LIMITE_SEMANAL_ATINGIDO', fn () => $this->marcar1($ref, $terca, '08:00', self::chave(2)));
        self::assertSame(0, $this->ocupadas($terca, '08:00'));
        $this->recusa('FORA_DA_JANELA', fn () => $this->marcar1($ref, self::dia(0), '08:00', self::chave(3)));
        self::assertSame($primeira, $this->marcar1($ref, $terca, '09:00', self::chave(1)), 'o mesmo pedido repetido devolve a mesma marcação');
        self::assertSame(1, (int) $this->db->valor('SELECT COUNT(*) FROM marcacoes'));

        $this->db->executar('UPDATE vagas SET ocupadas = capacidade WHERE posto_id = ? AND data = ?', [$this->posto, date('Y-m-d', (int) strtotime("{$this->segunda} -7 days"))]);
        $this->recusa('VAGA_ESGOTADA', fn () => $this->marcar1($ref, date('Y-m-d', (int) strtotime("{$this->segunda} -7 days")), '08:00', self::chave(4)));
    }

    public function testSuspensosPodemMarcarNoPostoEBloqueadosNao(): void
    {
        $ref = $this->novas()->criarConta(self::PESSOA, $this->actor);
        $this->db->actualizar('utentes', (int) $ref, ['suspenso_ate' => date('Y-m-d H:i:s', time() + 86400)]);
        $this->marcar1($ref, $this->segunda, '08:00', self::chave(1));
        $this->db->actualizar('utentes', (int) $ref, ['estado' => 'BLOQUEADO']);
        $this->recusa('CONTA_BLOQUEADA', fn () => $this->novas()->identificar(self::PESSOA, $this->actor));
        $this->naoEncontra(fn () => $this->marcar1($ref, date('Y-m-d', (int) strtotime("{$this->segunda} +7 days")), '08:00', self::chave(2)));
    }

    public function testAReferenciaSoServeAQuemAPediuENosSeusPostos(): void
    {
        $ref = $this->novas()->criarConta(self::PESSOA, $this->actor);
        foreach (['', (string) (int) $ref, ((int) $ref + 1) . strstr($ref, '-'), " {$ref}"] as $falsa) {
            $this->naoEncontra(fn () => $this->novas()->utente($falsa, $this->actor));
        }
        $this->naoEncontra(fn () => $this->novas()->utente($ref, ['id' => $this->actor['id'] + 1] + $this->actor));
        for ($i = 1; $i <= 300; $i++) { // assinaturas que começam por 9e88… também têm de servir
            $actor = ['id' => $i] + $this->actor;
            self::assertSame((int) $ref, (int) $this->novas()->utente((string) $this->novas()->identificar(self::PESSOA, $actor), $actor)['id']);
        }
        $this->actor['postos'] = [$this->posto + 1000];
        $this->naoEncontra(fn () => $this->marcar1($ref, $this->segunda, '08:00', self::chave(1)));
        self::assertSame(0, $this->ocupadas($this->segunda, '08:00'));
    }

    public function testComEmailAPessoaDefineASenhaEEntra(): void
    {
        $this->novas()->criarConta(['email' => 'teresa@siga.test'] + self::PESSOA, $this->actor);
        $this->definirSenhaEEntrar('teresa@siga.test');
    }

    public function testAcrescentarEmailSoAQuemNaoTem(): void
    {
        $ref = $this->novas()->criarConta(self::PESSOA, $this->actor);
        $outra = ['numero_documento' => '004455668LA041', 'telemovel' => '923445567', 'email' => 'outra@siga.test'] + self::PESSOA;
        $this->novas()->criarConta($outra, $this->actor);
        $this->campoErrado('email', fn () => $this->novas()->acrescentarEmail($ref, ['email' => 'outra@siga.test'], $this->actor));
        $this->campoErrado('email', fn () => $this->novas()->acrescentarEmail($ref, ['email' => ''], $this->actor));
        $this->novas()->acrescentarEmail($ref, ['email' => 'teresa@siga.test'], $this->actor);
        $this->recusa('ESTADO_INVALIDO', fn () => $this->novas()->acrescentarEmail($ref, ['email' => 'ladrao@siga.test'], $this->actor));
        $this->definirSenhaEEntrar('teresa@siga.test');
    }

    public function testDadosErradosAoCriar(): void
    {
        foreach (['aceita_termos' => '', 'nome_completo' => '', 'telemovel' => '12', 'numero_documento' => 'ABC', 'email' => 'x@', 'data_nascimento' => ''] as $campo => $valor) {
            $this->campoErrado($campo, fn () => $this->novas()->criarConta([$campo => $valor] + self::PESSOA, $this->actor));
        }
        $this->campoErrado('numero_documento', fn () => $this->novas()->identificar(['tipo_documento_id' => 1, 'numero_documento' => 'ABC'], $this->actor));
        $this->novas()->criarConta(self::PESSOA, $this->actor);
        $this->campoErrado('numero_documento', fn () => $this->novas()->criarConta(['telemovel' => '923445567'] + self::PESSOA, $this->actor));
        $this->campoErrado('telemovel', fn () => $this->novas()->criarConta(['numero_documento' => '004455668LA041'] + self::PESSOA, $this->actor));
    }

    public function testAContaSemEmailComMarcacoesNaoEApagada(): void
    {
        $com = $this->novas()->criarConta(self::PESSOA, $this->actor);
        $this->marcar1($com, $this->segunda, '08:00', self::chave(1));
        $sem = $this->novas()->criarConta(['numero_documento' => '004455668LA041', 'telemovel' => '923445567'] + self::PESSOA, $this->actor);
        $this->db->executar('UPDATE utentes SET criado_em = NOW() - INTERVAL 8 DAY');
        App::contentor()->get(UtenteRepository::class)->apagarNaoVerificadas();
        self::assertNotFalse($this->db->valor('SELECT 1 FROM utentes WHERE id = ?', [(int) $com]));
        self::assertFalse($this->db->valor('SELECT 1 FROM utentes WHERE id = ?', [(int) $sem]));
    }

    private function definirSenhaEEntrar(string $email): void
    {
        self::assertSame(['conta_criada_posto:EMAIL'], array_values(array_unique($this->avisos())));
        $corpo = (string) $this->db->valor('SELECT corpo FROM notificacoes WHERE destino = ?', [$email]);
        self::assertSame(1, preg_match('~/redefinir-senha/([0-9a-f]{64})~', $corpo, $c), $corpo);
        $contas = App::contentor()->get(ContaService::class);
        $contas->redefinirSenha(['token' => $c[1], 'senha' => 'cadeira7azul', 'senha_confirmacao' => 'cadeira7azul']);
        $id = $contas->autenticar($email, 'cadeira7azul', '127.0.0.1');
        self::assertNotNull($this->db->valor('SELECT email_verificado_em FROM utentes WHERE id = ?', [$id]));
    }

    private function marcar1(string $ref, string $data, string $hora, string $chave, string $origem = 'BALCAO'): int
    {
        $vaga = (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $data, $hora]);

        return $this->novas()->marcar($ref, $vaga, $origem, 'Cadeira de rodas', $chave, $this->actor);
    }

    private static function chave(int $n): string
    {
        return "00000000-0000-4000-8000-00000000000{$n}";
    }

    private function ocupadas(string $data, string $hora): int
    {
        return (int) $this->db->valor('SELECT ocupadas FROM vagas WHERE posto_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $data, $hora]);
    }

    /** @return list<string> */
    private function avisos(): array
    {
        return array_map(static fn (array $n): string => "{$n['modelo_chave']}:{$n['canal']}", $this->db->linhas('SELECT modelo_chave, canal FROM notificacoes ORDER BY id'));
    }

    private function campoErrado(string $campo, callable $accao): void
    {
        try {
            $accao();
            self::fail("Devia recusar {$campo}.");
        } catch (ErroValidacao $erro) {
            self::assertSame([$campo], array_keys($erro->campos));
        }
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

    private function novas(): MarcacaoNoPostoService
    {
        return App::contentor()->get(MarcacaoNoPostoService::class);
    }
}
