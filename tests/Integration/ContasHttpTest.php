<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Notificacoes\Services\NotificacaoService;

final class ContasHttpTest extends CasoHttp
{
    public function testRegistoVerificacaoLoginELogout(): void
    {
        $c = $this->utente();
        $linha = $this->db->linha('SELECT * FROM utentes');
        self::assertSame('+244923000001', $linha['telemovel']);
        self::assertNull($linha['email_verificado_em']);
        self::assertStringNotContainsString(self::SENHA, json_encode($this->db->linhas('SELECT dados_depois FROM auditoria')));

        $token = $this->ultimaMensagem('conta_verificar_email', '~/verificar-email/([a-f0-9]{64})~');
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM tokens WHERE token_hash = ?', [$token]), 'token em claro');
        self::assertSame(200, $c->pedir('GET', "/verificar-email/{$token}")[0]);
        self::assertNull($this->db->valor('SELECT email_verificado_em FROM utentes'), 'abrir a página não pode confirmar');
        self::assertSame(200, $c->api('auth/verificar-email', ['token' => $token])[0]);
        self::assertNotNull($this->db->valor('SELECT email_verificado_em FROM utentes'));
        self::assertSame('TOKEN_INVALIDO', $c->api('auth/verificar-email', ['token' => $token])[1]['erro']['codigo']);

        [$estado, $perfil] = $c->pedir('GET', '/api/v1/perfil');
        self::assertSame(200, $estado);
        self::assertArrayNotHasKey('senha_hash', $perfil['data']);

        self::assertSame(200, $c->api('auth/logout')[0]);
        self::assertSame(401, $c->pedir('GET', '/api/v1/perfil')[0]);
    }

    public function testRn10DuplicadosDizemQualEOCampo(): void
    {
        $this->utente(1);
        foreach (['email', 'telemovel'] as $campo) {
            $this->db->executar('DELETE FROM limites_pedidos');
            $dados = [$campo => self::registo(1)[$campo]] + self::registo(2);
            [$estado, $resposta] = $this->cliente()->api('auth/registo', $dados);
            self::assertSame(422, $estado);
            self::assertSame([$campo], array_keys($resposta['erro']['campos']));
        }
        // O documento só se junta depois do registo.
        $c = $this->utente(2);
        $this->db->executar('UPDATE utentes SET numero_documento = NULL, tipo_documento_id = NULL WHERE email = ?', ['utente2@siga.test']);
        $dados = ['numero_documento' => self::registo(1)['numero_documento']] + self::registo(2);
        self::assertSame(['numero_documento'], array_keys($c->api('perfil', $dados, 'PUT')[1]['erro']['campos']));
    }

    public function testORegistoSoPedeOEssencialEOPerfilAceitaOQueFalta(): void
    {
        $c = $this->cliente();
        $c->pedir('GET', '/registo');
        foreach (['numero_documento', 'data_nascimento', 'nif', 'senha_confirmacao'] as $campo) {
            self::assertStringNotContainsString("name=\"{$campo}\"", $c->corpo);
        }
        $essencial = array_intersect_key(self::registo(), array_flip(['nome_completo', 'telemovel', 'email', 'senha', 'aceita_termos']));
        self::assertSame(201, $c->api('auth/registo', $essencial)[0], $c->corpo);
        self::assertSame(200, $this->login($c)[0]);
        foreach (['/conta', '/conta/perfil', '/conta/dados.json', '/conta/dependentes'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', $pagina)[0], $pagina);
        }

        $perfil = ['nome_completo' => 'Utente Mudado', 'telemovel' => '923000001', 'tipo_documento_id' => '1', 'numero_documento' => '', 'data_nascimento' => ''];
        self::assertSame(200, $c->api('perfil', $perfil, 'PUT')[0], $c->corpo);
        self::assertSame(['Utente Mudado', null, null], array_values($this->db->linha('SELECT nome_completo, tipo_documento_id, numero_documento FROM utentes') ?? []));
        self::assertSame(422, $c->api('perfil', ['numero_documento' => '123'] + $perfil, 'PUT')[0]);
        self::assertSame(200, $c->api('perfil', ['numero_documento' => '000000001LA041'] + $perfil, 'PUT')[0], 'juntar pela primeira vez não pede a senha');
        self::assertSame(['numero_documento'], array_keys($c->api('perfil', $perfil, 'PUT')[1]['erro']['campos']), 'depois já não se tira');
    }

    public function testRegistoInvalidoMostraTodosOsCamposENaoGastaOLimite(): void
    {
        for ($i = 0; $i < 4; $i++) {
            [$estado, $resposta] = $this->cliente()->api('auth/registo', ['email' => 'mau', 'senha' => 'curta']);
            self::assertSame(422, $estado);
        }
        self::assertArrayHasKey('aceita_termos', $resposta['erro']['campos']);
        self::assertArrayHasKey('telemovel', $resposta['erro']['campos']);

        foreach ([1, 2, 3] as $n) {
            self::assertSame(201, $this->cliente()->api('auth/registo', self::registo($n))[0]);
        }
        $c = $this->cliente();
        self::assertSame(429, $c->api('auth/registo', self::registo(4))[0]);
        self::assertGreaterThan(0, (int) $c->cabecalhos['retry-after']);
    }

    public function testCincoFalhasBloqueiamMesmoComASenhaCerta(): void
    {
        $this->utente();
        for ($i = 0; $i < 5; $i++) {
            $this->db->executar('DELETE FROM limites_pedidos');
            self::assertSame('CREDENCIAIS_INVALIDAS', $this->login($this->cliente(), senha: 'errada123')[1]['erro']['codigo']);
        }
        $this->db->executar('DELETE FROM limites_pedidos');
        self::assertSame('LOGIN_BLOQUEADO', $this->login($this->cliente())[1]['erro']['codigo']);

        $this->db->executar('UPDATE utentes SET bloqueado_login_ate = NOW() - INTERVAL 1 SECOND');
        self::assertSame(200, $this->login($this->cliente())[0]);
    }

    public function testLimiteDeLoginPorMinuto(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $this->login($this->cliente(), 9)[0]);
        }
        self::assertSame(429, $this->login($this->cliente(), 9)[0]);
    }

    public function testRecuperarSenhaNaoRevelaContasETerminaAsSessoes(): void
    {
        $c = $this->utente();
        $novo = $this->cliente();
        self::assertSame($novo->api('auth/recuperar-senha', ['email' => 'ninguem@siga.test']), $novo->api('auth/recuperar-senha', ['email' => 'utente1@siga.test']));
        self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM notificacoes WHERE modelo_chave = 'conta_recuperar_senha'"));

        $token = $this->ultimaMensagem('conta_recuperar_senha', '~/redefinir-senha/([a-f0-9]{64})~');
        $pedido = ['token' => $token, 'senha' => 'outra8senha', 'senha_confirmacao' => 'outra8senha'];
        self::assertSame(422, $novo->api('auth/redefinir-senha', ['senha' => 'x'] + $pedido)[0]);
        self::assertSame(200, $novo->api('auth/redefinir-senha', $pedido)[0]);
        self::assertSame(422, $novo->api('auth/redefinir-senha', $pedido)[0], 'o link só serve uma vez');

        self::assertSame(401, $c->pedir('GET', '/api/v1/perfil')[0]);
        self::assertSame(422, $this->login($this->cliente())[0]);
        self::assertSame(200, $this->login($this->cliente(), senha: 'outra8senha')[0]);
    }

    public function testTokenExpiradoNaoServe(): void
    {
        $c = $this->utente();
        $token = $this->ultimaMensagem('conta_verificar_email', '~/verificar-email/([a-f0-9]{64})~');
        $this->db->executar('UPDATE tokens SET expira_em = NOW() - INTERVAL 1 SECOND');
        self::assertSame(422, $c->api('auth/verificar-email', ['token' => $token])[0]);
    }

    public function testMudarODocumentoExigeASenhaEFicaNaAuditoria(): void
    {
        $c = $this->utente();
        $dados = ['numero_documento' => '999999999LA999', 'telemovel' => '+244923000009'] + self::registo();

        self::assertSame(['senha_actual'], array_keys($c->api('perfil', $dados, 'PUT')[1]['erro']['campos']));
        self::assertSame(422, $c->api('perfil', ['senha_actual' => 'errada123'] + $dados, 'PUT')[0]);
        self::assertSame(200, $c->api('perfil', ['senha_actual' => self::SENHA] + $dados, 'PUT')[0]);
        self::assertSame('utente1@siga.test', $this->db->valor('SELECT email FROM utentes'), 'o email não se muda aqui');

        $registo = $this->db->linha("SELECT * FROM auditoria WHERE accao = 'conta.perfil_alterado'");
        self::assertEquals(['numero_documento' => '000000001LA041', 'telemovel' => '+244923000001'], json_decode($registo['dados_antes'], true));
        self::assertEquals((int) $this->db->valor('SELECT id FROM utentes'), (int) $registo['actor_id']);
        self::assertSame('127.0.0.1', inet_ntop($registo['ip']));
    }

    public function testCodigoSmsTemMaximoDeTentativasEMudarONumeroAnulaAVerificacao(): void
    {
        $c = $this->utente();
        self::assertSame(200, $c->api('auth/otp/enviar')[0]);
        $codigo = $this->ultimaMensagem('conta_otp', '~(\d{6})~');
        $errado = $codigo === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $c->api('auth/otp/validar', ['codigo' => $errado])[0]);
        }
        self::assertSame(422, $c->api('auth/otp/validar', ['codigo' => $codigo])[0], 'esgotou as tentativas');

        $c->api('auth/otp/enviar');
        self::assertSame(200, $c->api('auth/otp/validar', ['codigo' => $this->ultimaMensagem('conta_otp', '~(\d{6})~')])[0]);
        self::assertNotNull($this->db->valor('SELECT telemovel_verificado_em FROM utentes'));

        $c->api('perfil', ['telemovel' => '923000008'] + self::registo(), 'PUT');
        self::assertNull($this->db->valor('SELECT telemovel_verificado_em FROM utentes'));
    }

    public function testMudarASenhaMantemSoEstaSessao(): void
    {
        $a = $this->utente();
        $b = $this->cliente();
        $this->login($b);
        $dados = ['senha_actual' => self::SENHA, 'senha_nova' => 'outra8senha', 'senha_confirmacao' => 'outra8senha'];
        self::assertSame(200, $a->api('perfil/senha', $dados)[0]);
        self::assertSame(200, $a->pedir('GET', '/api/v1/perfil')[0]);
        self::assertSame(401, $b->pedir('GET', '/api/v1/perfil')[0]);
    }

    public function testNinguemTerminaASessaoDeOutro(): void
    {
        $a = $this->utente(1);
        $b = $this->utente(2);
        $sessaoB = $this->db->valor("SELECT s.id FROM sessoes s JOIN utentes u ON u.id = s.utente_id WHERE u.email = 'utente2@siga.test'");
        self::assertSame(404, $a->api("perfil/sessoes/{$sessaoB}/terminar")[0]);
        self::assertSame(200, $b->pedir('GET', '/api/v1/perfil')[0]);
    }

    public function testLembrarMeSobreviveAoFimDaSessaoPhpENaoAoLogout(): void
    {
        $c = $this->utente();
        $c->api('auth/logout');
        $this->login($c, lembrar: true);
        $guardado = $c->cookies['siga_lembrar'];

        $outroDia = $this->cliente();
        $outroDia->cookies = ['siga_lembrar' => $guardado];
        self::assertSame(200, $outroDia->pedir('GET', '/api/v1/perfil')[0]);

        self::assertSame(200, $c->api('auth/logout')[0]);
        $depois = $this->cliente();
        $depois->cookies = ['siga_lembrar' => $guardado];
        self::assertSame(401, $depois->pedir('GET', '/api/v1/perfil')[0]);
    }

    public function testSessaoParadaExpira(): void
    {
        $c = $this->utente();
        self::assertEqualsWithDelta(30, (int) $this->db->valor('SELECT TIMESTAMPDIFF(MINUTE, NOW(), MAX(expira_em)) FROM sessoes'), 1);
        $this->db->executar('UPDATE sessoes SET expira_em = NOW() - INTERVAL 1 SECOND');
        self::assertSame(401, $c->pedir('GET', '/api/v1/perfil')[0]);
    }

    public function testContaBloqueadaPerdeLogoOAcesso(): void
    {
        $c = $this->utente();
        $this->db->executar("UPDATE utentes SET estado = 'BLOQUEADO'");
        self::assertSame(401, $c->pedir('GET', '/api/v1/perfil')[0]);
        self::assertSame('CONTA_BLOQUEADA', $this->login($this->cliente())[1]['erro']['codigo']);
    }

    public function testPedidosSemCsrfOuSemSessao(): void
    {
        self::assertSame(419, $this->cliente()->pedir('POST', '/api/v1/auth/login', ['email' => 'a@b.co', 'senha' => 'x'])[0]);
        $c = $this->cliente();
        self::assertSame(302, $c->pedir('GET', '/conta/perfil')[0]);
        self::assertStringContainsString('/entrar?next=%2Fconta%2Fperfil', $c->cabecalhos['location']);
    }

    public function testNomeComHtmlApareceEscapado(): void
    {
        $c = $this->cliente();
        $c->api('auth/registo', ['nome_completo' => '<script>x</script> Silva'] + self::registo());
        $this->login($c);
        self::assertSame(200, $c->pedir('GET', '/conta/perfil')[0]);
        self::assertStringNotContainsString('<script>x', $c->corpo);
        self::assertStringContainsString('&lt;script&gt;x', $c->corpo);
    }

    public function testRn11ContasPorVerificarSaoApagadasAoFimDe7Dias(): void
    {
        $this->utente(1);
        $this->utente(2);
        $this->db->executar("UPDATE utentes SET criado_em = NOW() - INTERVAL 8 DAY");
        $this->db->executar("UPDATE utentes SET email_verificado_em = NOW() WHERE email = 'utente2@siga.test'");
        self::assertSame(1, App::contentor()->get(UtenteRepository::class)->apagarNaoVerificadas());
        self::assertSame('utente2@siga.test', $this->db->valor('SELECT email FROM utentes'));
    }

    public function testEnvioDaFilaApagaOsLinksDeAcesso(): void
    {
        $this->utente();
        $servico = App::contentor()->get(NotificacaoService::class);
        self::assertSame(['enviadas' => 1, 'falhadas' => 0], $servico->enviarPendentes());
        self::assertSame(['estado' => 'ENVIADA', 'corpo' => ''], $this->db->linha('SELECT estado, corpo FROM notificacoes'));
        self::assertSame(['enviadas' => 0, 'falhadas' => 0], $servico->enviarPendentes());
    }
}
