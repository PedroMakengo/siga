<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\FuncionarioService;
use App\Modules\Admin\Services\PerfilService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Fila\Services\BalcaoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Senha;

/** Funcionários (RF-59) e perfis (RF-60). */
final class EquipaTest extends CasoComBase
{
    use ConfiguraPosto;

    private int $outroPosto;
    private int $admin;
    private int $gestor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $entidade = $this->db->valor('SELECT entidade_id FROM postos WHERE id = ?', [$this->posto]);
        $this->outroPosto = $this->db->inserir('postos', ['entidade_id' => $entidade, 'codigo' => 'TST02', 'nome' => 'Outro posto', 'provincia' => 'Luanda', 'municipio' => 'X', 'morada' => 'Y']);
        $this->admin = $this->conta('Administrador');
        $this->gestor = $this->conta('Gestor de estabelecimento', $this->posto);
    }

    public function testCriarContaEnviaASenhaENaoAGuardaNaAuditoria(): void
    {
        $id = $this->servico()->criar($this->dados(['telemovel' => '923 111 222', 'balcoes' => [$this->balcoes[0]]]), $this->actor($this->gestor));

        $f = $this->servico()->obter($id, $this->actor($this->gestor));
        self::assertSame([[$this->posto], [$this->balcoes[0]], '+244923111222', 1], [$f['postos'], $f['balcoes'], $f['telemovel'], (int) $f['deve_mudar_senha']]);
        $corpo = (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE modelo_chave = 'funcionario_boas_vindas' AND destino = 'nova@siga.test'");
        self::assertSame(1, preg_match('/provisória: ([0-9a-f]{16})/u', $corpo, $c), $corpo);
        self::assertTrue(Senha::confere($c[1], $this->db->valor('SELECT senha_hash FROM funcionarios WHERE id = ?', [$id])));
        $registo = (string) $this->db->valor("SELECT dados_depois FROM auditoria WHERE accao = 'funcionario.criado' AND entidade_id = ?", [$id]);
        self::assertStringContainsString('nova@siga.test', $registo);
        self::assertStringNotContainsString($c[1], $registo);
        self::assertStringNotContainsString('senha', $registo);
    }

    public function testGestorSoCriaRecepcaoEAtendentesNosSeusPostos(): void
    {
        $gestor = $this->actor($this->gestor);
        self::assertEqualsCanonicalizing(['Recepcionista', 'Atendente', 'Médico'], array_column($this->servico()->perfisPossiveis($gestor), 'nome'));
        foreach (['Administrador', 'Gestor central', 'Gestor de estabelecimento'] as $perfil) {
            self::assertSame('perfil_id', $this->campoErrado(fn () => $this->servico()->criar($this->dados(['perfil_id' => $this->perfil($perfil)]), $gestor)), $perfil);
        }
        self::assertSame('postos', $this->campoErrado(fn () => $this->servico()->criar($this->dados(['postos' => [$this->posto, $this->outroPosto]]), $gestor)));
        self::assertSame('postos', $this->campoErrado(fn () => $this->servico()->criar($this->dados(['postos' => []]), $gestor)));
        self::assertSame('email', $this->campoErrado(fn () => $this->servico()->criar($this->dados(['email' => 'CONTA' . $this->admin . '@siga.test']), $gestor)));
    }

    public function testGestorVeOsSeusMasNaoGereQuemPodeMaisNemQuemTrabalhaNoutroPosto(): void
    {
        $gestor = $this->actor($this->gestor);
        $atendente = $this->conta('Atendente', $this->posto);
        $partilhado = $this->conta('Atendente', $this->posto, $this->outroPosto);
        $colega = $this->conta('Gestor de estabelecimento', $this->posto);
        $longe = $this->conta('Atendente', $this->outroPosto);

        $vistos = array_map(intval(...), array_column($this->servico()->listar([], $gestor)->linhas, 'id'));
        self::assertEqualsCanonicalizing([$this->gestor, $atendente, $partilhado, $colega], $vistos);
        self::assertTrue($this->servico()->obter($atendente, $gestor)['pode_gerir']);
        foreach ([$partilhado, $colega, $this->gestor] as $id) {
            self::assertFalse($this->servico()->obter($id, $gestor)['pode_gerir']);
            foreach ([fn () => $this->servico()->definirActivo($id, false, $gestor), fn () => $this->servico()->reporAcesso($id, $gestor), fn () => $this->servico()->actualizar($id, $this->dados(), $gestor)] as $accao) {
                self::assertSame('SEM_PERMISSAO', $this->codigo($accao));
            }
        }
        foreach ([$longe, $this->admin] as $id) {
            try {
                $this->servico()->obter($id, $gestor);
                self::fail('Não devia ver esta conta.');
            } catch (NaoEncontrado) {
            }
        }
        self::assertSame('SEM_PERMISSAO', $this->codigo(fn () => $this->servico()->definirActivo($this->admin, false, $this->actor($this->admin))), 'o próprio');
    }

    public function testNinguemDaMaisPermissoesDoQueAsSuas(): void
    {
        $perfil = $this->perfis()->criar(['nome' => 'Recursos humanos', 'ambito' => 'GLOBAL'], $this->actor($this->admin));
        $this->perfis()->definirPermissoes(['perfis' => [$perfil => ['funcionarios.gerir', 'perfis.gerir', 'agenda.ver']]], $this->actor($this->admin));
        $rh = $this->actor($this->conta('Recursos humanos'));

        self::assertSame(['Recursos humanos'], array_column($this->servico()->perfisPossiveis($rh), 'nome'));
        self::assertSame('SEM_PERMISSAO', $this->codigo(fn () => $this->servico()->reporAcesso($this->admin, $rh)));
        $novo = $this->perfis()->criar(['nome' => 'Ajudante', 'ambito' => 'GLOBAL'], $rh);
        self::assertSame('SEM_PERMISSAO', $this->codigo(fn () => $this->perfis()->definirPermissoes(['perfis' => [$novo => ['parametros.gerir']]], $rh)));
        self::assertSame('SEM_PERMISSAO', $this->codigo(fn () => $this->perfis()->criar(['nome' => 'Cópia', 'ambito' => 'GLOBAL', 'copiar_de' => $this->perfil('Administrador')], $rh)));
        self::assertSame('PERFIL_FIXO', $this->codigo(fn () => $this->perfis()->definirPermissoes(['perfis' => [$perfil => ['agenda.ver']]], $rh)), 'o seu perfil');
    }

    public function testMudarDePerfilTerminaAsSessoesEFechaOBalcao(): void
    {
        $id = $this->conta('Atendente', $this->posto);
        $this->sessao($id);
        $this->balcao()->abrir(['balcao_id' => $this->balcoes[0]], $id, $this->daqui());
        $admin = $this->actor($this->admin);

        $this->servico()->actualizar($id, $this->dados(['nome' => 'Outro Nome', 'balcoes' => [$this->balcoes[0]]]), $admin);
        self::assertSame(1, $this->sessoesAbertas($id), 'mudar só o nome não expulsa ninguém');
        self::assertNotNull($this->balcao()->estado($id)['sessao']);
        $registo = $this->db->linha("SELECT dados_antes, dados_depois FROM auditoria WHERE accao = 'funcionario.actualizado' AND entidade_id = ?", [$id]);
        self::assertSame((string) $this->balcoes[0], json_decode($registo['dados_depois'], true)['balcoes']);
        self::assertArrayNotHasKey('perfil_id', json_decode($registo['dados_depois'], true));

        $this->servico()->actualizar($id, $this->dados(['perfil_id' => $this->perfil('Gestor central')]), $admin);
        self::assertSame([0, []], [$this->sessoesAbertas($id), $this->servico()->obter($id, $admin)['postos']]);
        self::assertNull($this->balcao()->estado($id)['sessao']);
    }

    public function testDesactivarTiraOAcessoMasNaoAMeioDeUmAtendimento(): void
    {
        $id = $this->conta('Atendente', $this->posto);
        $this->sessao($id);
        $this->balcao()->abrir(['balcao_id' => $this->balcoes[0]], $id, $this->daqui());
        $senha = $this->db->inserir('senhas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => date('Y-m-d'), 'numero' => 'Z001', 'token' => bin2hex(random_bytes(16)), 'sequencia' => 1,
            'tipo' => 'WALKIN', 'emitida_em' => date('Y-m-d H:i:s'), 'ordem_em' => date('Y-m-d H:i:s'), 'estado' => 'EM_ATENDIMENTO', 'balcao_id' => $this->balcoes[0], 'funcionario_id' => $id]);
        $admin = $this->actor($this->admin);

        self::assertSame('SENHA_ACTIVA', $this->codigo(fn () => $this->servico()->definirActivo($id, false, $admin)));
        $this->db->actualizar('senhas', $senha, ['estado' => 'CONCLUIDA']);
        // Num pedido verdadeiro, o erro anterior desfazia tudo.
        $this->db->actualizar('funcionarios', $id, ['activo' => 1]);
        $this->servico()->definirActivo($id, false, $admin);
        self::assertSame(0, $this->sessoesAbertas($id));
        self::assertNull($this->contas()->activo($id));
        self::assertSame('ESTADO_INVALIDO', $this->codigo(fn () => $this->servico()->reporAcesso($id, $admin)));
        self::assertCount(1, $this->servico()->listar(['estado' => 'inactivos', 'posto_id' => (string) $this->posto], $admin)->linhas);
        $this->servico()->definirActivo($id, true, $admin);
        self::assertNotNull($this->contas()->activo($id));
    }

    public function testReporAcessoDesligaOSegundoFactorEEnviaNovaSenha(): void
    {
        $id = $this->conta('Atendente', $this->posto);
        $this->db->actualizar('funcionarios', $id, ['dois_fatores_secret' => 'ABC', 'deve_mudar_senha' => 0]);
        $this->sessao($id);
        $this->servico()->reporAcesso($id, $this->actor($this->gestor));
        $f = $this->db->linha('SELECT senha_hash, dois_fatores_secret, deve_mudar_senha FROM funcionarios WHERE id = ?', [$id]);
        preg_match('/provisória: ([0-9a-f]{16})/u', (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE modelo_chave = 'funcionario_acesso_reposto'"), $c);
        self::assertTrue(Senha::confere($c[1], $f['senha_hash']));
        self::assertSame([null, 1, 0], [$f['dois_fatores_secret'], (int) $f['deve_mudar_senha'], $this->sessoesAbertas($id)]);
    }

    public function testSoAbreOsBalcoesQueLheForamDados(): void
    {
        $id = $this->conta('Atendente', $this->posto);
        $this->db->inserir('funcionario_balcoes', ['funcionario_id' => $id, 'balcao_id' => $this->balcoes[1]]);
        try {
            $this->balcao()->abrir(['balcao_id' => $this->balcoes[0]], $id, $this->daqui());
            self::fail('Este balcão não é dele.');
        } catch (NaoEncontrado) {
        }
        $this->balcao()->abrir(['balcao_id' => $this->balcoes[1]], $id, $this->daqui());
        self::assertSame('2', $this->balcao()->estado($id)['sessao']['balcao']);
    }

    public function testMatrizDePerfis(): void
    {
        $admin = $this->actor($this->admin);
        $atendente = $this->perfil('Atendente');
        $antes = $this->permissoes('Recepcionista');
        $this->perfis()->definirPermissoes(['perfis' => [$atendente => ['', 'fila.atender', 'nao.existe']]], $admin);
        self::assertSame(['fila.atender'], $this->permissoes('Atendente'));
        self::assertSame($antes, $this->permissoes('Recepcionista'), 'os que não vieram ficam como estavam');
        $registo = $this->db->linha("SELECT dados_antes FROM auditoria WHERE accao = 'perfil.permissoes_alteradas'");
        self::assertEqualsCanonicalizing(['agenda.ver', 'fila.ver'], json_decode($registo['dados_antes'], true)['retiradas']);

        self::assertSame('PERMISSAO_GLOBAL', $this->codigo(fn () => $this->perfis()->definirPermissoes(['perfis' => [$atendente => ['auditoria.ver']]], $admin)));
        self::assertSame('PERFIL_FIXO', $this->codigo(fn () => $this->perfis()->definirPermissoes(['perfis' => [$this->perfil('Administrador') => []]], $admin)));
        self::assertSame('PERFIL_FIXO', $this->codigo(fn () => $this->perfis()->mudarNome($this->perfil('Administrador'), ['nome' => 'Chefe'])));
        self::assertSame('PERFIL_EM_USO', $this->codigo(fn () => $this->perfis()->apagar($this->perfil('Gestor de estabelecimento'))));

        $novo = $this->perfis()->criar(['nome' => 'Supervisor', 'ambito' => 'POSTO', 'copiar_de' => $this->perfil('Administrador')], $admin);
        self::assertSame([], array_intersect(PerfilService::SO_GLOBAIS, $this->permissoes('Supervisor')));
        self::assertSame('nome', $this->campoErrado(fn () => $this->perfis()->mudarNome($novo, ['nome' => 'Atendente'])));
        $this->perfis()->apagar($novo);
        self::assertFalse($this->db->valor("SELECT id FROM perfis WHERE nome = 'Supervisor'"));
    }

    /** @param array<string, mixed> $mais @return array<string, mixed> */
    private function dados(array $mais = []): array
    {
        return $mais + ['nome' => 'Pessoa Nova', 'email' => 'nova@siga.test', 'perfil_id' => $this->perfil('Atendente'), 'postos' => [$this->posto]];
    }

    private function conta(string $perfil, int ...$postos): int
    {
        $id = $this->db->inserir('funcionarios', ['nome' => $perfil, 'email' => bin2hex(random_bytes(4)) . '@siga.test', 'perfil_id' => $this->perfil($perfil), 'senha_hash' => 'x']);
        $this->db->actualizar('funcionarios', $id, ['email' => "conta{$id}@siga.test"]);
        foreach ($postos as $posto) {
            $this->db->inserir('funcionario_postos', ['funcionario_id' => $id, 'posto_id' => $posto]);
        }

        return $id;
    }

    private function sessao(int $funcionario): void
    {
        $this->db->executar("INSERT INTO sessoes (token_hash, funcionario_id, expira_em) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)", [bin2hex(random_bytes(32)), $funcionario]);
    }

    private function sessoesAbertas(int $funcionario): int
    {
        return (int) $this->db->valor('SELECT COUNT(*) FROM sessoes WHERE funcionario_id = ? AND terminada_em IS NULL', [$funcionario]);
    }

    private function perfil(string $nome): int
    {
        return (int) $this->db->valor('SELECT id FROM perfis WHERE nome = ?', [$nome]);
    }

    /** @return list<string> */
    private function permissoes(string $perfil): array
    {
        return array_column($this->perfis()->listar(), 'permissoes', 'nome')[$perfil];
    }

    /** @return array<string, mixed> */
    private function actor(int $id): array
    {
        return $this->contas()->activo($id) ?? [];
    }

    private function codigo(callable $accao): string
    {
        try {
            $accao();
        } catch (ErroDominio $erro) {
            return $erro->codigo;
        }

        return 'nenhum erro';
    }

    private function campoErrado(callable $accao): string
    {
        try {
            $accao();
        } catch (ErroValidacao $erro) {
            return (string) array_key_first($erro->campos ?? []);
        }

        return 'nenhum erro';
    }

    private function daqui(): Ambito
    {
        return Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto]]);
    }

    private function contas(): FuncionarioRepository
    {
        return App::contentor()->get(FuncionarioRepository::class);
    }

    private function servico(): FuncionarioService
    {
        return App::contentor()->get(FuncionarioService::class);
    }

    private function perfis(): PerfilService
    {
        return App::contentor()->get(PerfilService::class);
    }

    private function balcao(): BalcaoService
    {
        return App::contentor()->get(BalcaoService::class);
    }
}
