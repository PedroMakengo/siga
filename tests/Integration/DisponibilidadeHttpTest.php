<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Disponibilidade\Services\GeradorVagas;

final class DisponibilidadeHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        App::contentor()->get(GeradorVagas::class)->actualizarPosto($this->posto);
    }

    public function testUtenteConsultaDiasEHoras(): void
    {
        $dia = self::dia(5);
        $base = "/api/v1/disponibilidade/%s?posto_id={$this->posto}&servico_id={$this->servico}";
        $dias = sprintf($base, 'dias') . '&mes=' . substr($dia, 0, 7);
        self::assertSame(401, $this->cliente()->pedir('GET', $dias)[0]);
        self::assertSame(302, $this->cliente()->pedir('GET', '/marcar')[0]);

        $c = $this->utente();
        [$estado, $resposta] = $c->pedir('GET', $dias);
        self::assertSame(200, $estado, $c->corpo);
        self::assertSame(['data' => $dia, 'estado' => 'disponivel', 'livres' => 16], array_column($resposta['data']['dias'], null, 'data')[$dia]);
        self::assertSame(self::dia(30), $resposta['data']['ultimo']);

        $horas = $c->pedir('GET', sprintf($base, 'horas') . "&data={$dia}")[1]['data']['horas'];
        self::assertCount(8, $horas);
        self::assertSame(['08:00', '08:15', 2], [$horas[0]['hora'], $horas[0]['fim'], $horas[0]['livres']]);

        // Um período cheio continua na lista, sem lugares.
        $this->db->executar('UPDATE utentes SET email_verificado_em = NOW()');
        $this->db->executar('UPDATE vagas SET ocupadas = capacidade WHERE id = ?', [$horas[0]['vaga_id']]);
        $cheio = $c->pedir('GET', sprintf($base, 'horas') . "&data={$dia}")[1]['data']['horas'];
        self::assertSame([8, 0], [count($cheio), $cheio[0]['livres']]);
        self::assertSame(409, $c->api('marcacoes/reservar', ['vaga_id' => $horas[0]['vaga_id']])[0]);

        self::assertSame(422, $c->pedir('GET', sprintf($base, 'dias') . '&mes=2026-13')[0]);
        self::assertSame(422, $c->pedir('GET', sprintf($base, 'horas') . '&data[]=x')[0]);
        self::assertSame(404, $c->pedir('GET', '/api/v1/disponibilidade/horas?posto_id=999999&servico_id=1&data=' . $dia)[0]);

        // Os passos: 1, posto e serviço; 2, documentos; 3, data e hora.
        $marcar = "/marcar?posto={$this->posto}&servico={$this->servico}";
        foreach (['' => 2, '&passo=1' => 1, '&passo=3' => 3, "&data={$dia}" => 3] as $extra => $passo) {
            self::assertSame(200, $c->pedir('GET', $marcar . $extra)[0]);
            self::assertStringContainsString("data-numero=\"{$passo}\"", $c->corpo, $extra);
            self::assertSame($passo === 3, str_contains($c->corpo, 'id="calendario"'), $extra);
        }
        foreach (['', '?posto[]=1&servico=x', "?posto={$this->posto}&servico=999999"] as $query) {
            self::assertSame(200, $c->pedir('GET', "/marcar{$query}")[0], $query);
            self::assertStringContainsString('data-numero="1"', $c->corpo, $query);
        }
    }

    public function testLimiteDePedidosPorMinuto(): void
    {
        $c = $this->utente();
        $caminho = "/api/v1/disponibilidade/horas?posto_id={$this->posto}&servico_id={$this->servico}&data=" . self::dia(5);
        self::assertSame(200, $c->pedir('GET', $caminho)[0]);
        $this->db->executar('UPDATE limites_pedidos SET contagem = 60');
        self::assertSame(429, $c->pedir('GET', $caminho)[0]);
    }

    public function testGestorSoBloqueiaEGeraNoSeuPosto(): void
    {
        $gestor = $this->criarFuncionario('Gestor de estabelecimento');
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $gestor, 'posto_id' => $this->posto]);
        $outro = $this->db->inserir('postos', ['entidade_id' => $this->db->valor('SELECT entidade_id FROM postos WHERE id = ?', [$this->posto]),
            'codigo' => 'TST02', 'nome' => 'Outro posto', 'provincia' => 'Luanda', 'municipio' => 'X', 'morada' => 'Y']);
        $c = $this->cliente(true);
        $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);

        $dia = self::dia(5);
        $dados = ['inicio' => "{$dia}T08:00", 'fim' => "{$dia}T09:00", 'motivo' => '<script>alert(1)</script>', 'servico_id' => '', 'balcao_id' => ''];
        self::assertSame(422, $c->api('admin/bloqueios', $dados + ['posto_id' => $outro])[0]);
        [$estado, $resposta] = $c->api('admin/bloqueios', $dados + ['posto_id' => $this->posto]);
        self::assertSame(201, $estado, $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/bloqueios')[0]);
        self::assertStringContainsString('Posto de teste', $c->corpo);
        self::assertStringNotContainsString('Outro posto', $c->corpo);
        self::assertStringNotContainsString('<script>alert', $c->corpo);
        self::assertStringContainsString('Marcados', $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/feriados')[0]);
        self::assertStringNotContainsString('form-feriado', $c->corpo, 'o gestor só vê os feriados');

        $deOutro = $this->db->inserir('bloqueios', ['posto_id' => $outro, 'inicio' => "{$dia} 08:00", 'fim' => "{$dia} 09:00", 'motivo' => 'x', 'criado_por' => $gestor]);
        self::assertSame(404, $c->api("admin/bloqueios/{$deOutro}", [], 'DELETE')[0]);
        self::assertSame(200, $c->api("admin/bloqueios/{$resposta['data']['id']}", [], 'DELETE')[0]);

        $periodo = ['de' => self::dia(40), 'ate' => self::dia(41)];
        self::assertSame(404, $c->api('admin/vagas/gerar', $periodo + ['posto_id' => $outro])[0]);
        self::assertSame(32, $c->api('admin/vagas/gerar', $periodo + ['posto_id' => $this->posto, 'simular' => true])[1]['data']['criadas']);
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM vagas WHERE data > ?', [self::dia(31)]));
        self::assertSame(200, $c->api('admin/vagas/gerar', $periodo + ['posto_id' => $this->posto])[0]);
        self::assertSame(422, $c->api('admin/vagas/gerar', ['de' => self::dia(1), 'ate' => self::dia(200), 'posto_id' => $this->posto])[0]);
        self::assertSame(200, $c->pedir('GET', "/admin/postos/{$this->posto}/vagas")[0]);
    }

    public function testBloqueioComMarcacoesERecusadoENaoMudaNada(): void
    {
        $dia = self::dia(5);
        $this->utente();
        $this->marcar((int) $this->db->valor('SELECT id FROM utentes'), $dia, '08:00');
        $this->criarFuncionario('Gestor de estabelecimento');
        $this->db->executar('INSERT INTO funcionario_postos (funcionario_id, posto_id) SELECT id, ? FROM funcionarios', [$this->posto]);
        $c = $this->cliente(true);
        $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);

        $dados = ['posto_id' => $this->posto, 'inicio' => "{$dia}T08:00", 'fim' => "{$dia}T09:00", 'motivo' => 'Obras'];
        [$estado, $resposta] = $c->api('admin/bloqueios', $dados);
        self::assertSame([409, 'TEM_MARCACOES'], [$estado, $resposta['erro']['codigo']], $c->corpo);
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM bloqueios'));
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM vagas WHERE bloqueada = 1 OR capacidade <> 2'));

        // A pré-visualização não grava nada, e dentro do período não há para onde mover: vai para a hora livre mais próxima.
        [$estado, $resposta] = $c->pedir('GET', '/api/v1/admin/bloqueios/impacto?' . http_build_query($dados));
        self::assertSame([200, 'Teste', ['data' => $dia, 'hora' => '09:00']], [$estado, $resposta['data'][0]['nome'], $resposta['data'][0]['destino']], $c->corpo);
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM bloqueios'));
        self::assertSame(422, $c->api('admin/bloqueios', $dados + ['accao_marcacoes' => 'APAGAR'])[0]);

        // Com um só balcão bloqueado, o outro ainda atende a marcação.
        self::assertSame(201, $c->api('admin/bloqueios', $dados + ['balcao_id' => $this->balcoes[0]])[0], $c->corpo);
        self::assertSame(1, (int) $this->db->valor("SELECT capacidade FROM vagas WHERE data = ? AND hora_inicio = '08:00'", [$dia]));
        // Bloquear também o segundo já a deixava sem lugar.
        self::assertSame(409, $c->api('admin/bloqueios', $dados + ['balcao_id' => $this->balcoes[1]])[0]);
        [$estado, $resposta] = $c->api('admin/bloqueios', $dados + ['balcao_id' => $this->balcoes[1], 'accao_marcacoes' => 'CANCELAR']);
        self::assertSame([201, 1, true], [$estado, $resposta['data']['canceladas'], isset($resposta['data']['aviso'])], $c->corpo);
        self::assertSame('POSTO', $this->db->valor('SELECT cancelada_por FROM marcacoes'));
    }

    public function testSuspensoesNoBackoffice(): void
    {
        $this->utente();
        $id = (int) $this->db->valor('SELECT id FROM utentes');
        $this->marcar($id, self::dia(5), '08:00');
        $this->db->executar('UPDATE utentes SET suspenso_ate = NOW() + INTERVAL 5 DAY');
        $this->criarFuncionario('Recepcionista');
        $this->db->executar('INSERT INTO funcionario_postos (funcionario_id, posto_id) SELECT id, ? FROM funcionarios', [$this->posto]);
        $c = $this->cliente(true);
        $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);

        // A recepção vê, mas não levanta.
        self::assertSame(200, $c->pedir('GET', '/admin/utentes?estado=suspensos')[0]);
        self::assertStringContainsString('Utente Número 1', $c->corpo);
        self::assertSame(200, $c->pedir('GET', "/admin/utentes/{$id}")[0]);
        self::assertStringNotContainsString('levantar-suspensao', $c->corpo);
        self::assertSame(403, $c->api("admin/utentes/{$id}/levantar-suspensao", ['motivo' => 'Engano'])[0]);
        $this->db->executar("UPDATE funcionarios SET perfil_id = (SELECT id FROM perfis WHERE nome = 'Gestor de estabelecimento')");
        self::assertSame(200, $c->api("admin/utentes/{$id}/levantar-suspensao", ['motivo' => 'Engano'])[0], $c->corpo);
        self::assertNull($this->db->valor('SELECT suspenso_ate FROM utentes'));
    }

    public function testAtendenteNaoBloqueiaNemGera(): void
    {
        $this->criarFuncionario('Atendente');
        $c = $this->cliente(true);
        $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);
        self::assertSame(403, $c->api('admin/bloqueios', [])[0]);
        self::assertSame(403, $c->api('admin/vagas/gerar', [])[0]);
    }
}
