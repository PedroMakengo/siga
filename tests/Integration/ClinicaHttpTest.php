<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Disponibilidade\Services\GeradorVagas;

/** Marcar numa clínica, do registo à recepção (SDD 16 §16.4). */
final class ClinicaHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto('saude');
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
    }

    public function testDoConsentimentoAMarcacaoParaUmFilho(): void
    {
        $c = $this->cliente();
        $c->pedir('GET', '/registo');
        self::assertStringNotContainsString('name="consente_saude"', $c->corpo, 'só se pede ao marcar numa clínica');
        self::assertSame(201, $c->api('auth/registo', self::registo())[0], $c->corpo);
        $this->comDocumento();
        self::assertSame(200, $this->login($c)[0]);
        $this->db->executar('UPDATE utentes SET email_verificado_em = NOW()');

        self::assertSame(200, $c->pedir('GET', '/conta/dependentes')[0]);
        [$estado, $r] = $c->api('marcacoes/reservar', ['vaga_id' => $this->vaga('08:00')]);
        self::assertSame(201, $estado, $c->corpo);
        $id = $r['data']['marcacao_id'];
        [$estado, $r] = $c->api('perfil/dependentes', ['nome_completo' => 'Nelo <b>Cassule</b>', 'data_nascimento' => '2020-03-04', 'parentesco' => 'FILHO', 'numero_documento' => '', 'consente_saude' => 'on', 'marcacao' => (string) $id]);
        self::assertSame(201, $estado, $c->corpo);
        self::assertStringEndsWith("/marcar?marcacao={$id}&para={$r['data']['id']}", $r['data']['seguinte']);
        $nelo = $r['data']['id'];
        self::assertSame(200, $c->pedir('GET', "/marcar?marcacao={$id}&para={$nelo}")[0]);
        self::assertStringContainsString("value=\"{$nelo}\" checked", $c->corpo);
        self::assertStringContainsString('name="consente_saude"', $c->corpo, 'é a primeira vez numa clínica');
        self::assertStringNotContainsString('name="consente_saude" aria-describedby="campo-consente_saude-erro" checked', $c->corpo, 'nunca vem marcado');

        $c->fixos = ['Idempotency-Key: aaaaaaaa-0000-4000-9000-000000000001'];
        [$estado, $r] = $c->api("marcacoes/{$id}/confirmar", ['leu_documentos' => 'on', 'consente_saude' => 'on', 'dependente_id' => (string) $nelo, 'observacoes' => 'Tem asma']);
        self::assertSame([200, 'Nelo <b>Cassule</b>'], [$estado, $r['data']['para'] ?? null], $c->corpo);
        $c->fixos = [];
        foreach (['/conta', '/conta/marcacoes', "/conta/marcacoes/{$id}", '/conta/dependentes', '/conta/seguranca'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', $pagina)[0], $pagina);
            self::assertStringNotContainsString('<b>Cassule', $c->corpo, $pagina);
        }
        self::assertSame(200, $c->pedir('GET', "/marcacoes/{$id}/comprovativo.pdf")[0]);
        self::assertSame(409, $c->api("perfil/dependentes/{$nelo}", [], 'DELETE')[0]);
        self::assertSame(409, $c->api('perfil/consentimento', [], 'DELETE')[0]);

        // Na recepção: o texto só vem quando é pedido.
        $func = $this->criarFuncionario('Recepcionista');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $func, 'posto_id' => $this->posto]);
        $f = $this->cliente(true);
        self::assertSame(200, $f->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF])[0], $f->corpo);
        self::assertSame(200, $f->pedir('GET', "/admin/agenda/{$id}")[0]);
        self::assertStringNotContainsString('Tem asma', $f->corpo);
        self::assertStringContainsString("data-ver-observacoes=\"{$id}\"", $f->corpo);
        self::assertStringContainsString('Utente Número 1', $f->corpo, 'o responsável');
        self::assertSame(405, $f->pedir('GET', "/api/v1/admin/agenda/{$id}/observacoes")[0]);
        self::assertSame('Tem asma', $f->api("admin/agenda/{$id}/observacoes")[1]['data']['observacoes'] ?? null, $f->corpo);

        // Marcar por telefone para outra pessoa a cargo.
        $documento = ['posto_id' => (string) $this->posto, 'tipo_documento_id' => '1', 'numero_documento' => self::registo()['numero_documento']];
        $ref = $f->api('admin/agenda/nova/utente', $documento)[1]['data']['utente'];
        [$estado, $r] = $f->api('admin/agenda/nova/dependente', ['utente' => $ref, 'nome_completo' => 'Avó Joana', 'data_nascimento' => '1945-01-01', 'parentesco' => 'PAIS', 'consente_saude' => 'on']);
        self::assertSame(201, $estado, $f->corpo);
        self::assertSame(200, $f->pedir('GET', "/admin/agenda/nova?posto_id={$this->posto}&servico_id={$this->servico}&utente={$ref}")[0]);
        self::assertStringContainsString('Avó Joana', $f->corpo);
        $this->db->executar('UPDATE servicos SET limite_semanal = 0 WHERE id = ?', [$this->servico]);
        $f->fixos = ['Idempotency-Key: aaaaaaaa-0000-4000-9000-000000000002'];
        [$estado, $n] = $f->api('admin/agenda/nova', ['utente' => $ref, 'vaga_id' => (string) $this->vaga('09:00'), 'origem' => 'TELEFONE', 'observacoes' => '', 'dependente_id' => (string) $r['data']['id']]);
        self::assertSame(201, $estado, $f->corpo);
        self::assertSame('Avó Joana', $this->db->valor('SELECT nome_snapshot FROM marcacoes WHERE id = ?', [$n['data']['id']]));
    }

    /** O mesmo utente marca num posto e num salão: o tipo escolhe os estabelecimentos, e só as clínicas pedem consentimento. */
    public function testAMesmaContaMarcaEmEstabelecimentosDeVariosTipos(): void
    {
        (require dirname(__DIR__, 2) . '/database/seeds/demo.php')($this->db);
        $c = $this->cliente();
        $c->api('auth/registo', self::registo());
        $this->comDocumento();
        $this->login($c);
        $this->db->executar('UPDATE utentes SET email_verificado_em = NOW()');

        $c->pedir('GET', '/marcar');
        foreach (['Serviços públicos', 'Saúde', 'Beleza', 'Restaurantes'] as $tipo) {
            self::assertMatchesRegularExpression("#<a href=\"[^\"]*/marcar\\?tipo=\\w+\"[^>]*>.*?{$tipo}</a>#s", $c->corpo);
        }
        $c->pedir('GET', '/marcar?tipo=beleza');
        self::assertStringContainsString('Salão Kianda', $c->corpo);
        self::assertStringNotContainsString('Posto de teste', $c->corpo);
        $c->pedir('GET', '/postos?tipo=saude');
        self::assertStringContainsString('Posto de teste', $c->corpo);
        self::assertStringNotContainsString('Salão Kianda', $c->corpo);
        $c->pedir('GET', '/servicos?tipo=restaurante');
        self::assertStringContainsString('Mesa para 2 pessoas', $c->corpo);
        self::assertStringNotContainsString('Emissão de BI', $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/servicos?tipo=nada')[0]);

        $salao = (int) $this->db->valor("SELECT id FROM postos WHERE codigo = 'SAL01'");
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($salao);
        $vaga = (int) $this->db->valor("SELECT v.id FROM vagas v JOIN servicos s ON s.id = v.servico_id WHERE v.posto_id = ? AND s.codigo = 'CORTE' AND v.data > CURDATE() + INTERVAL 1 DAY ORDER BY v.data, v.hora_inicio LIMIT 1", [$salao]);
        [$estado, $r] = $c->api('marcacoes/reservar', ['vaga_id' => $vaga]);
        self::assertSame(201, $estado, $c->corpo);
        $c->pedir('GET', "/marcar?marcacao={$r['data']['marcacao_id']}");
        self::assertStringNotContainsString('name="consente_saude"', $c->corpo);
        $c->fixos = ['Idempotency-Key: aaaaaaaa-0000-4000-9000-000000000003'];
        self::assertSame(200, $c->api("marcacoes/{$r['data']['marcacao_id']}/confirmar", ['leu_documentos' => 'on'])[0], $c->corpo);
    }

    private function vaga(string $hora): int
    {
        return (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $this->servico, self::dia(3), $hora]);
    }
}
