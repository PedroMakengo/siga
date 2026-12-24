<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Auth\Services\FuncionarioAuthService;
use App\Shared\Totp;

final class BackofficeHttpTest extends CasoHttp
{
    public function testAtendenteEntraSoComSenhaESoVeOQueLhePertence(): void
    {
        $this->criarFuncionario('Atendente');
        $c = $this->cliente(true);
        self::assertSame(302, $c->pedir('GET', '/admin')[0]);
        self::assertSame([200, null], [$this->entrar($c)[0], $this->entrar($c)[1]['data']]);

        self::assertSame(302, $c->pedir('GET', '/admin')[0]);
        self::assertStringEndsWith('/admin/balcao', $c->cabecalhos['location'], 'quem não vê números começa no seu ecrã');
        self::assertSame(200, $c->pedir('GET', '/admin/balcao')[0]);
        self::assertStringNotContainsString('/admin/perfis', $c->corpo);
        self::assertSame(403, $c->pedir('GET', '/admin/perfis')[0]);
    }

    public function testAdministradorTemDeAssociarOSegundoFactor(): void
    {
        $this->criarFuncionario('Administrador');
        $c = $this->cliente(true);
        self::assertSame('/admin/codigo', $this->entrar($c)[1]['data']['seguinte']);
        self::assertSame(302, $c->pedir('GET', '/admin')[0], 'a senha sozinha não chega');

        $c->pedir('GET', '/admin/codigo');
        self::assertSame(1, preg_match('~<code[^>]*>([A-Z2-7 ]+)</code>~', $c->corpo, $m));
        $segredo = str_replace(' ', '', $m[1]);
        self::assertSame(422, $c->api('admin/auth/codigo', ['codigo' => 'abcdef'])[0]);
        self::assertNull($this->db->valor('SELECT dois_fatores_secret FROM funcionarios'));

        $codigo = Totp::codigo($segredo, intdiv(time(), 30));
        self::assertSame(200, $c->api('admin/auth/codigo', ['codigo' => $codigo])[0]);
        self::assertSame(200, $c->pedir('GET', '/admin/perfis')[0]);

        // No login seguinte já não mostra o segredo, e o mesmo código não serve outra vez.
        $d = $this->cliente(true);
        $this->entrar($d);
        $d->pedir('GET', '/admin/codigo');
        self::assertStringNotContainsString('<code', $d->corpo);
        self::assertSame(422, $d->api('admin/auth/codigo', ['codigo' => $codigo])[0]);
        $seguinte = Totp::codigo($segredo, intdiv(time(), 30) + 1);
        self::assertSame(200, $d->api('admin/auth/codigo', ['codigo' => $seguinte])[0]);
    }

    public function testCodigoSemPassarPelaSenhaNaoEntra(): void
    {
        self::assertSame(401, $this->cliente(true)->api('admin/auth/codigo', ['codigo' => '123456'])[0]);
    }

    public function testSenhaProvisoriaTemDeSerMudada(): void
    {
        $this->criarFuncionario('Recepcionista', true);
        $c = $this->cliente(true);
        $this->entrar($c);
        self::assertSame(302, $c->pedir('GET', '/admin/recepcao')[0]);
        self::assertStringEndsWith('/admin/senha', $c->cabecalhos['location']);

        $dados = static fn (string $nova): array => ['senha_actual' => self::SENHA_STAFF, 'senha_nova' => $nova, 'senha_confirmacao' => $nova];
        self::assertSame(422, $c->api('admin/auth/senha', $dados('curta1'))[0]);
        self::assertSame(422, $c->api('admin/auth/senha', $dados(self::SENHA_STAFF))[0]);
        self::assertSame(200, $c->api('admin/auth/senha', $dados('mesa-redonda-41'))[0]);
        self::assertSame(200, $c->pedir('GET', '/admin/recepcao')[0]);
    }

    public function testAsSessoesDoPortalEDoBackofficeNaoSeMisturam(): void
    {
        $utente = $this->utente();
        self::assertSame(302, $utente->pedir('GET', '/admin')[0]);

        // Nem copiando o identificador da sessão de um cookie para o outro.
        $trocado = $this->cliente(true);
        $trocado->cookies = ['siga_staff' => $utente->cookies['siga_utente']];
        self::assertSame(302, $trocado->pedir('GET', '/admin')[0]);
    }

    public function testCincoFalhasBloqueiamEAvisamOAdministrador(): void
    {
        $id = $this->criarFuncionario('Administrador');
        for ($i = 0; $i < 5; $i++) {
            $this->db->executar('DELETE FROM limites_pedidos');
            $this->entrar($this->cliente(true), 'errada');
        }
        $this->db->executar('DELETE FROM limites_pedidos');
        self::assertSame('LOGIN_BLOQUEADO', $this->entrar($this->cliente(true))[1]['erro']['codigo']);
        self::assertSame('staff@siga.test', $this->db->valor("SELECT destino FROM notificacoes WHERE modelo_chave = 'alerta_funcionario_bloqueado'"));
        self::assertSame($id, (int) $this->db->valor("SELECT entidade_id FROM auditoria WHERE accao = 'funcionario.login_bloqueado'"));
    }

    public function testDesactivarOFuncionarioCortaASessao(): void
    {
        $this->criarFuncionario('Atendente');
        $c = $this->cliente(true);
        $this->entrar($c);
        $this->db->executar('UPDATE funcionarios SET activo = 0');
        self::assertSame(302, $c->pedir('GET', '/admin')[0]);
    }

    public function testReporAcesso(): void
    {
        $this->criarFuncionario('Atendente');
        $c = $this->cliente(true);
        $this->entrar($c);
        $senha = App::contentor()->get(FuncionarioAuthService::class)->repor('staff@siga.test');

        self::assertSame(302, $c->pedir('GET', '/admin')[0]);
        self::assertSame(422, $this->entrar($c)[0]);
        self::assertSame(200, $this->entrar($c, $senha)[0]);
        $c->pedir('GET', '/admin');
        self::assertStringEndsWith('/admin/senha', $c->cabecalhos['location']);
    }

    /** @return array{int, array<string, mixed>|null} */
    private function entrar(Cliente $cliente, string $senha = self::SENHA_STAFF): array
    {
        return $cliente->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => $senha]);
    }
}
