<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Totp;

/** Funcionários, perfis, agenda e auditoria com pedidos verdadeiros. */
final class EquipaHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function tearDown(): void
    {
        $this->db->executar("DELETE pp FROM perfil_permissoes pp JOIN perfis p ON p.id = pp.perfil_id WHERE p.nome LIKE 'Teste%'");
        parent::tearDown();
        $this->db->executar("DELETE FROM perfis WHERE nome LIKE 'Teste%'");
    }

    public function testAdministradorCriaUmaContaEAPessoaEntra(): void
    {
        $this->configurarPosto();
        $this->criarFuncionario('Administrador');
        $c = $this->entrar();
        $perfil = (int) $this->db->valor("SELECT id FROM perfis WHERE nome = 'Atendente'");
        self::assertSame(422, $c->api('admin/funcionarios', ['nome' => 'A'])[0]);
        [$estado, $r] = $c->api('admin/funcionarios', ['nome' => 'Nova <b>Pessoa', 'email' => 'nova@siga.test', 'telemovel' => '', 'perfil_id' => (string) $perfil, 'postos' => [(string) $this->posto], 'balcoes' => [(string) $this->balcoes[0]]]);
        self::assertSame(201, $estado, $c->corpo);
        $id = $r['data']['id'];
        foreach (['funcionarios', 'funcionarios?q=nova&perfil_id=' . $perfil . '&posto_id=' . $this->posto, 'funcionarios?q[]=x', 'funcionarios/novo', "funcionarios/{$id}?criado=1", 'perfis', 'perfis?vista=comparar', 'perfis?perfil=999', 'perfis?perfil[]=x', 'agenda', 'agenda?vista=semana', 'agenda?data=nada&posto_id=x', 'auditoria', 'auditoria?de=nada', 'auditoria?entidade=funcionarios'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina . $c->corpo);
            self::assertStringNotContainsString('<b>Pessoa', $c->corpo);
        }
        self::assertStringEndsWith("/admin/funcionarios/{$id}?criado=1", $r['data']['seguinte']);
        $c->pedir('GET', "/admin/funcionarios/{$id}?criado=1");
        self::assertStringContainsString('está criada', $c->corpo);
        self::assertStringNotContainsString('form-funcionario', $c->corpo, 'depois de registar, não volta a mostrar o formulário');
        self::assertSame(200, $c->pedir('GET', '/api/v1/admin/auditoria.csv?entidade=funcionarios')[0]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $c->corpo);
        self::assertStringContainsString('Utilizador criado', $c->corpo);
        self::assertSame('funcionario.criado', $c->pedir('GET', '/api/v1/admin/auditoria?accao=funcionario.criado')[1]['data'][0]['accao']);

        self::assertSame(200, $c->pedir('GET', "/admin/auditoria?entidade=funcionarios&entidade_id={$id}&accao=posto.criado")[0]);
        self::assertStringContainsString('Utilizador criado', $c->corpo, 'uma acção de outro assunto é ignorada');
        self::assertStringContainsString("/admin/funcionarios/{$id}\"", $c->corpo);
        self::assertStringContainsString('<dt>Perfil</dt><dd><ins>Atendente</ins>', $c->corpo, 'o nome em vez do número');
        foreach (['auditoria?de=2026-13-01', 'auditoria?de[]=x&entidade[]=y', 'auditoria?entidade=postos&entidade_id=999999', 'auditoria?actor_tipo=SISTEMA&pagina=9'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina);
        }

        $senha = $this->ultimaMensagem('funcionario_boas_vindas', '/provisória: ([0-9a-f]{16})/u');
        $nova = $this->cliente(true);
        self::assertSame(422, $nova->api('admin/auth/login', ['email' => 'nova@siga.test', 'senha' => substr($senha, 1)])[0]);
        self::assertSame(200, $nova->api('admin/auth/login', ['email' => ' nova@siga.test ', 'senha' => "\u{A0}{$senha} \r\n"])[0], 'copiada do email com espaços');
        self::assertSame(302, $nova->pedir('GET', '/admin/agenda')[0], 'primeiro muda a senha');
        self::assertSame(200, $nova->api('admin/auth/senha', ['senha_actual' => "{$senha} ", 'senha_nova' => 'outra-janela-55', 'senha_confirmacao' => 'outra-janela-55'])[0]);
        self::assertSame(200, $nova->pedir('GET', '/admin/agenda')[0]);
        self::assertSame(200, $nova->pedir('GET', '/admin/balcao')[0]);
        self::assertStringContainsString('value="' . $this->balcoes[0] . '"', $nova->corpo);
        self::assertStringNotContainsString('<option value="' . $this->balcoes[1] . '"', $nova->corpo);
        foreach (['funcionarios', 'perfis', 'auditoria'] as $pagina) {
            self::assertSame(403, $nova->pedir('GET', "/admin/{$pagina}")[0]);
        }

        // As permissões e a desactivação valem para quem já entrou.
        [, $r] = $c->api('admin/perfis', ['nome' => 'Teste A', 'ambito' => 'POSTO']);
        self::assertSame(200, $c->api('admin/perfis/permissoes', ['perfis' => [$r['data']['id'] => ['', 'fila.atender']]], 'PUT')[0], $c->corpo);
        self::assertStringEndsWith("/admin/perfis?perfil={$r['data']['id']}", $r['data']['seguinte']);
        self::assertSame(200, $c->pedir('GET', "/admin/perfis?perfil={$r['data']['id']}")[0]);
        self::assertStringContainsString('value="fila.atender" checked', $c->corpo);
        self::assertStringNotContainsString('value="auditoria.ver"', $c->corpo, 'só para perfis de todos os postos');
        $this->db->actualizar('funcionarios', $id, ['perfil_id' => $r['data']['id']]);
        self::assertSame(403, $nova->pedir('GET', '/admin/agenda')[0]);
        $this->db->inserir('sessoes_balcao', ['funcionario_id' => $id, 'balcao_id' => $this->balcoes[0], 'inicio' => date('Y-m-d H:i:s')]);
        self::assertSame(200, $c->pedir('GET', '/admin/funcionarios?q=nova@siga')[0]);
        self::assertStringContainsString('No balcão ', $c->corpo);
        self::assertSame(200, $c->api("admin/funcionarios/{$id}/desactivar")[0], $c->corpo);
        self::assertSame(302, $nova->pedir('GET', '/admin/balcao')[0]);
        self::assertSame(200, $c->pedir('GET', '/admin/funcionarios?q=nova@siga&estado=inactivos')[0]);
        self::assertStringContainsString('Activos <span>0</span>', $c->corpo);
        self::assertStringContainsString('Inactivos <span>1</span>', $c->corpo);
        self::assertStringContainsString("admin/funcionarios/{$id}\"", $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/admin/funcionarios/{$id}")[0]);
        self::assertStringContainsString('Conta inactiva.', $c->corpo);
        self::assertSame(422, $c->api('admin/perfis', ['nome' => 'Atendente', 'ambito' => 'POSTO'])[0]);
        self::assertSame(403, $c->api("admin/perfis/{$this->db->valor("SELECT id FROM perfis WHERE nome = 'Administrador'")}", [], 'DELETE')[0]);
    }

    public function testRecepcaoUsaAAgenda(): void
    {
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $this->utente();
        $utente = (int) $this->db->valor('SELECT id FROM utentes');
        $this->db->actualizar('utentes', $utente, ['email_verificado_em' => date('Y-m-d H:i:s')]);
        $segunda = date('Y-m-d', (int) strtotime('monday next week +7 days'));
        $id = $this->marcar($utente, $segunda, '08:00');
        $f = $this->criarFuncionario('Recepcionista');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $f, 'posto_id' => $this->posto]);
        $c = $this->entrar();

        foreach (["agenda?data={$segunda}", "agenda?vista=semana&data={$segunda}", 'agenda?q=teste', "agenda/{$id}", "agenda/{$id}/reagendar"] as $pagina) {
            self::assertSame(200, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina . $c->corpo);
        }
        self::assertStringNotContainsString('relatorios/agenda.pdf', $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/admin/agenda/{$id}/comprovativo.pdf")[0]);
        self::assertStringStartsWith('%PDF', $c->corpo);
        self::assertSame(1, $c->pedir('GET', "/api/v1/admin/agenda?posto_id={$this->posto}&data={$segunda}")[1]['meta']['total']);
        self::assertSame(404, $c->pedir('GET', '/api/v1/admin/agenda')[0]);

        $terca = date('Y-m-d', (int) strtotime("{$segunda} +1 day"));
        $dias = array_column($c->pedir('GET', "/api/v1/admin/agenda/{$id}/dias?mes=" . substr($terca, 0, 7))[1]['data']['dias'], 'estado', 'data');
        self::assertSame('disponivel', $dias[$terca]);
        $horas = $c->pedir('GET', "/api/v1/admin/agenda/{$id}/horas?data={$terca}")[1]['data']['horas'];
        self::assertSame(200, $c->api("admin/agenda/{$id}/reagendar", ['vaga_id' => $horas[0]['vaga_id']])[0], $c->corpo);
        self::assertSame($terca, $this->db->valor('SELECT data FROM marcacoes WHERE id = ?', [$id]));

        self::assertArrayHasKey('pedido_por', $c->api("admin/agenda/{$id}/cancelar", ['motivo' => 'Desistiu'])[1]['erro']['campos']);
        self::assertSame(200, $c->api("admin/agenda/{$id}/cancelar", ['pedido_por' => 'UTENTE', 'motivo' => 'Desistiu'])[0], $c->corpo);
        self::assertSame(409, $c->api("admin/agenda/{$id}/cancelar", ['pedido_por' => 'UTENTE', 'motivo' => 'Desistiu'])[0]);
        self::assertSame(404, $c->pedir('GET', "/admin/agenda/{$id}/comprovativo.pdf")[0]);

        $this->db->executar('DELETE FROM funcionario_postos');
        foreach (["agenda/{$id}", "agenda/{$id}/reagendar"] as $pagina) {
            self::assertSame(404, $c->pedir('GET', "/admin/{$pagina}")[0]);
        }
        self::assertSame(404, $c->api("admin/agenda/{$id}/cancelar", ['pedido_por' => 'POSTO', 'motivo' => 'Teste'])[0]);
        self::assertSame(200, $c->pedir('GET', '/admin/agenda')[0]);
    }

    public function testRecepcaoMarcaEmNomeDeUmUtente(): void
    {
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
        $f = $this->criarFuncionario('Recepcionista');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $f, 'posto_id' => $this->posto]);
        $c = $this->entrar();
        self::assertSame(200, $c->pedir('GET', '/admin/agenda')[0]);
        self::assertStringContainsString("/admin/agenda/nova?posto_id={$this->posto}", $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/admin/agenda/nova?posto_id={$this->posto}")[0], $c->corpo);

        $pessoa = ['posto_id' => (string) $this->posto, 'tipo_documento_id' => '1', 'numero_documento' => '004455667LA041'];
        [$estado, $r] = $c->api('admin/agenda/nova/utente', $pessoa);
        self::assertSame([200, ['utente' => null]], [$estado, $r['data']], $c->corpo);
        [$estado, $r] = $c->api('admin/agenda/nova/conta', $pessoa + ['nome_completo' => 'Teresa <b>Cassule', 'data_nascimento' => '1950-03-02', 'telemovel' => '923445566', 'aceita_termos' => 'on']);
        self::assertSame(201, $estado, $c->corpo);
        $utente = $r['data']['utente'];
        self::assertSame($utente, $c->api('admin/agenda/nova/utente', $pessoa)[1]['data']['utente']);

        $consulta = http_build_query(['utente' => $utente, 'posto_id' => $this->posto, 'servico_id' => $this->servico]);
        foreach (["?utente={$utente}&criada=1", "?{$consulta}", '?utente=1.falsa', '?utente[]=x&posto_id=999'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', "/admin/agenda/nova{$pagina}")[0], $pagina . $c->corpo);
            self::assertStringNotContainsString('<b>Cassule', $c->corpo);
            self::assertStringNotContainsString('004455667LA041', $c->corpo, 'o documento aparece oculto');
        }
        $segunda = date('Y-m-d', (int) strtotime('monday next week +7 days'));
        $dias = array_column($c->pedir('GET', "/api/v1/admin/agenda/nova/dias?{$consulta}&mes=" . substr($segunda, 0, 7))[1]['data']['dias'], 'estado', 'data');
        self::assertSame('disponivel', $dias[$segunda]);
        $horas = $c->pedir('GET', "/api/v1/admin/agenda/nova/horas?{$consulta}&data={$segunda}")[1]['data']['horas'];
        self::assertSame(404, $c->pedir('GET', "/api/v1/admin/agenda/nova/horas?utente=1.falsa&posto_id={$this->posto}&servico_id={$this->servico}&data={$segunda}")[0]);

        $corpo = ['utente' => $utente, 'vaga_id' => $horas[0]['vaga_id'], 'origem' => 'TELEFONE', 'observacoes' => ''];
        self::assertSame(422, $c->api('admin/agenda/nova', $corpo)[0], 'falta a chave');
        $c->fixos = ['Idempotency-Key: 00000000-0000-4000-8000-000000000001'];
        self::assertArrayHasKey('origem', $c->api('admin/agenda/nova', ['origem' => 'ONLINE'] + $corpo)[1]['erro']['campos']);
        [$estado, $r] = $c->api('admin/agenda/nova', $corpo);
        self::assertSame(201, $estado, $c->corpo);
        self::assertSame($r['data']['id'], $c->api('admin/agenda/nova', $corpo)[1]['data']['id']);
        $c->fixos = ['Idempotency-Key: 00000000-0000-4000-8000-000000000002'];
        self::assertSame(409, $c->api('admin/agenda/nova', ['vaga_id' => $horas[1]['vaga_id']] + $corpo)[0]);

        self::assertSame(200, $c->pedir('GET', "/admin/agenda/{$r['data']['id']}?feito=marcada")[0], $c->corpo);
        self::assertStringContainsString('Por telefone', $c->corpo);
        self::assertStringContainsString('Sem email', $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/utentes/' . (int) $utente)[0], $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/utentes?q=cassule')[0], $c->corpo);
        self::assertStringContainsString('Sem email', $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/admin/agenda/nova?{$consulta}")[0]);
        self::assertStringContainsString("/admin/agenda/{$r['data']['id']}", $c->corpo, 'mostra a marcação que já tem');
        self::assertSame(200, $c->api('admin/agenda/nova/email', ['utente' => $utente, 'email' => 'teresa@siga.test'])[0], $c->corpo);
    }

    public function testCadaPerfilSoChegaAoQueLheCabe(): void
    {
        $this->criarFuncionario('Gestor central');
        $c = $this->entrar();
        foreach (['auditoria' => 200, 'agenda' => 200, 'perfis' => 403, 'funcionarios' => 403] as $pagina => $estado) {
            self::assertSame($estado, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina);
        }
        self::assertSame(403, $c->api('admin/agenda/1/cancelar', ['pedido_por' => 'POSTO', 'motivo' => 'Teste'])[0]);
        self::assertSame(403, $c->pedir('GET', '/admin/agenda/nova')[0]);
        self::assertSame(403, $c->api('admin/agenda/nova/utente', ['tipo_documento_id' => 1, 'numero_documento' => '004455667LA041'])[0]);
        self::assertSame(403, $c->api('admin/funcionarios', [])[0]);
        self::assertSame(401, $this->cliente(true)->pedir('GET', '/api/v1/admin/auditoria.csv')[0]);
    }

    private function entrar(): Cliente
    {
        $c = $this->cliente(true);
        [, $resposta] = $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);
        if (($resposta['data']['seguinte'] ?? null) !== null) {
            $c->pedir('GET', '/admin/codigo');
            preg_match('~<code[^>]*>([A-Z2-7 ]+)</code>~', $c->corpo, $m);
            self::assertSame(200, $c->api('admin/auth/codigo', ['codigo' => Totp::codigo(str_replace(' ', '', $m[1]), intdiv(time(), 30))])[0]);
        }

        return $c;
    }
}
