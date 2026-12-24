<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Shared\Totp;

/** Ecrãs, permissões e protecção de dados do S7, contra um servidor verdadeiro. */
final class MetricasHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
    }

    public function testPermissoesPorPerfil(): void
    {
        $periodo = '?de=2026-03-01&ate=2026-03-10';
        // Inicio, métricas, relatórios e utentes, mais a API e um relatório com nomes de funcionários.
        $caminhos = ['/admin', "/admin/metricas{$periodo}", "/admin/metricas/rede{$periodo}", '/admin/relatorios', '/admin/utentes', "/api/v1/admin/metricas/resumo{$periodo}",
            "/api/v1/admin/metricas/ranking{$periodo}&por=funcionario", "/api/v1/admin/relatorios/atendimentos.csv{$periodo}", "/api/v1/admin/relatorios/funcionarios.xlsx{$periodo}"];
        $esperado = [
            'Administrador' => [200, 200, 200, 200, 200, 200, 200, 200, 200],
            'Gestor de estabelecimento' => [200, 200, 200, 200, 200, 200, 200, 200, 200],
            'Atendente' => [null, 403, 403, 403, 403, 403, 403, 403, 403],
            'Recepcionista' => [null, 403, 403, 403, 200, 403, 403, 403, 403],
            'Gestor central' => [200, 200, 200, 200, 200, 200, 403, 200, 403],
        ];
        foreach ($esperado as $perfil => $estados) {
            $c = $this->entrar($perfil);
            foreach ($caminhos as $i => $caminho) {
                [$estado] = $c->pedir('GET', $caminho);
                self::assertLessThan(500, $estado, "{$perfil} {$caminho}: " . substr($c->corpo, 0, 500));
                if ($estados[$i] !== null) {
                    self::assertSame($estados[$i], $estado, "{$perfil} {$caminho}");
                }
            }
        }
        self::assertSame(401, $this->cliente(true)->pedir('GET', '/api/v1/admin/metricas/resumo')[0]);
    }

    public function testTempoRealSoDosSeusPostosEComEtag(): void
    {
        $c = $this->entrar('Gestor de estabelecimento');
        [$estado, $r] = $c->pedir('GET', '/api/v1/admin/metricas/tempo-real');
        self::assertSame([200, 0, 2], [$estado, $r['data']['marcados'], $r['data']['balcoes']], $c->corpo);
        $c->fixos = ['If-None-Match: ' . $c->cabecalhos['etag']];
        self::assertSame(304, $c->pedir('GET', '/api/v1/admin/metricas/tempo-real')[0]);
        $c->fixos = [];
        self::assertSame(404, $c->pedir('GET', '/api/v1/admin/metricas/tempo-real?posto_id=999999')[0]);
        self::assertSame(404, $c->pedir('GET', '/api/v1/admin/metricas/resumo?posto_id=999999')[0]);
        self::assertSame(422, $c->pedir('GET', '/api/v1/admin/metricas/series?indicador=x')[0]);
        // Um filtro mal escrito na página não dá uma página de erro.
        self::assertSame(200, $c->pedir('GET', '/admin/metricas?de=2026-13-45&ate=x')[0]);
        self::assertStringContainsString('Mostramos os últimos 30 dias', $c->corpo);
        // Os períodos prontos mantêm os outros filtros.
        self::assertSame(200, $c->pedir('GET', "/admin/metricas?de=2026-03-01&ate=2026-03-10&servico_id={$this->servico}")[0]);
        self::assertMatchesRegularExpression('/de=' . date('Y-m-d', strtotime('-6 days')) . '&amp;ate=' . date('Y-m-d') . "&amp;servico_id={$this->servico}\"/", $c->corpo);
    }

    public function testRelatoriosTemLimiteDePedidos(): void
    {
        $c = $this->entrar('Gestor de estabelecimento');
        $estados = [];
        for ($i = 0; $i < 21; $i++) {
            $estados[] = $c->pedir('GET', '/api/v1/admin/relatorios/atendimentos.csv?de=2026-03-01&ate=2026-03-01')[0];
        }
        self::assertSame([200, 429], [$estados[0], end($estados)]);
    }

    public function testUtenteAvaliaExportaEElimina(): void
    {
        $this->criarVagas();
        $c = $this->utente();
        $id = (int) $this->db->valor('SELECT id FROM utentes');
        $m = $this->marcar($id, self::dia(-1), '08:00', 'CONCLUIDA');
        self::assertSame(200, $c->pedir('GET', "/conta/marcacoes/{$m}")[0]);
        self::assertStringContainsString('Como correu o atendimento?', $c->corpo);
        $c->pedir('GET', '/conta');
        self::assertStringContainsString('Avaliar', $c->corpo);
        self::assertSame(422, $c->api("marcacoes/{$m}/avaliacao", ['nota' => '9'])[0]);
        self::assertSame(201, $c->api("marcacoes/{$m}/avaliacao", ['nota' => '5'])[0], $c->corpo);
        self::assertSame(409, $c->api("marcacoes/{$m}/avaliacao", ['nota' => '1'])[0]);
        $c->pedir('GET', "/conta/marcacoes/{$m}");
        self::assertStringContainsString('Obrigado pela sua avaliação: 5', $c->corpo);

        // Outra pessoa não vê nem avalia (IDOR).
        $outra = $this->utente(2);
        self::assertSame(404, $outra->pedir('GET', "/conta/marcacoes/{$m}")[0]);
        self::assertSame(404, $outra->api("marcacoes/{$m}/avaliacao", ['nota' => '1'])[0]);

        [$estado, $dados] = $c->pedir('GET', '/conta/dados.json');
        self::assertSame([200, 'utente1@siga.test', 1], [$estado, $dados['conta']['email'], count($dados['marcacoes'])]);
        self::assertStringStartsWith('attachment', $c->cabecalhos['content-disposition']);
        self::assertSame(302, $this->cliente()->pedir('GET', '/conta/dados.json')[0]);

        self::assertSame(422, $c->api('perfil/eliminar', ['senha_actual' => 'errada'])[0]);
        self::assertSame(200, $c->api('perfil/eliminar', ['senha_actual' => self::SENHA])[0], $c->corpo);
        self::assertSame(302, $c->pedir('GET', '/conta/marcacoes')[0], 'a sessão acabou');
        self::assertSame(422, $this->login($this->cliente())[0]);
    }

    public function testGestaoDeUtentes(): void
    {
        $this->criarVagas();
        $utente = $this->utente();
        $id = (int) $this->db->valor('SELECT id FROM utentes');
        $this->marcar($id, self::dia(-1), '08:00', 'FALTOU');
        $c = $this->entrar('Gestor de estabelecimento');
        [$estado, $r] = $c->pedir('GET', '/api/v1/admin/utentes?q=utente1');
        self::assertSame([200, $id], [$estado, (int) $r['data'][0]['id']], $c->corpo);
        self::assertStringNotContainsString('000000001LA041', $c->corpo, 'o documento só aparece inteiro na ficha');
        self::assertSame(200, $c->pedir('GET', "/admin/utentes/{$id}")[0]);
        self::assertStringContainsString('000000001LA041', $c->corpo);
        self::assertStringNotContainsString('Eliminar dados pessoais', $c->corpo);
        self::assertSame(403, $c->api("admin/utentes/{$id}/anonimizar", ['motivo' => 'Pedido'])[0]);
        self::assertSame(200, $c->api("admin/utentes/{$id}/bloquear", ['motivo' => 'Documento falso'])[0], $c->corpo);
        self::assertSame(302, $utente->pedir('GET', '/conta/marcacoes')[0], 'as sessões terminam logo');
        self::assertSame(200, $c->pedir('GET', "/admin/utentes/{$id}")[0]);
        self::assertStringContainsString('Documento falso', $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/utentes?estado=bloqueados')[0]);
        self::assertStringContainsString('Bloqueadas <span>1</span>', $c->corpo);
        self::assertStringContainsString("admin/utentes/{$id}\"", $c->corpo);
        self::assertSame(200, $c->api("admin/utentes/{$id}/desbloquear", ['motivo' => 'Engano'])[0]);
        $admin = $this->entrar('Administrador');
        self::assertSame(200, $admin->api("admin/utentes/{$id}/anonimizar", ['motivo' => 'Pedido'])[0], $admin->corpo);
        self::assertSame(404, $admin->pedir('GET', "/admin/utentes/{$id}")[0]);
    }

    public function testProcuraSemVagasContaUmaVezPorSessao(): void
    {
        $this->db->executar('INSERT INTO vagas (posto_id, servico_id, data, hora_inicio, hora_fim, capacidade, ocupadas) VALUES (?, ?, ?, ?, ?, 1, 1)', [$this->posto, $this->servico, self::dia(5), '08:00', '08:15']);
        $c = $this->utente();
        $caminho = '/api/v1/disponibilidade/dias?' . http_build_query(['posto_id' => $this->posto, 'servico_id' => $this->servico, 'mes' => substr(self::dia(5), 0, 7)]);
        self::assertSame(200, $c->pedir('GET', $caminho)[0], $c->corpo);
        $c->pedir('GET', $caminho);
        self::assertSame(['SEM_VAGAS', 1], array_values(array_map(static fn (mixed $v): mixed => is_numeric($v) ? (int) $v : $v, $this->db->linha('SELECT motivo, total FROM procura_nao_satisfeita') ?? [])));
    }

    public function testPaginasPublicasEPwa(): void
    {
        $c = $this->cliente();
        $c->pedir('GET', '/');
        self::assertStringContainsString('data-passos', $c->corpo);
        self::assertDoesNotMatchRegularExpression('/>[a-z]+\.[a-z_]+</', $c->corpo, 'uma chave de texto à vista');
        self::assertSame(200, $c->pedir('GET', '/ajuda')[0]);
        self::assertStringNotContainsString('{', strip_tags((string) preg_replace('#<(script|style).*?</\1>#s', '', $c->corpo)), 'faltam valores nos textos');
        self::assertSame(200, $c->pedir('GET', '/sem-ligacao')[0]);
        self::assertStringNotContainsString('csrf', $c->corpo);
        $raiz = dirname(__DIR__, 2) . '/public/';
        $manifesto = json_decode((string) file_get_contents("{$raiz}manifest.webmanifest"), true, 8, JSON_THROW_ON_ERROR);
        foreach ($manifesto['icons'] as $icone) {
            self::assertSame($icone['sizes'], implode('x', array_slice(getimagesize($raiz . $icone['src']) ?: [], 0, 2)));
        }
    }

    public function testCabecalhosDeSeguranca(): void
    {
        $c = $this->cliente();
        foreach (['/', '/entrar', '/ajuda', '/api/v1/auth/csrf', '/nao-existe'] as $caminho) {
            $c->pedir('GET', $caminho);
            $csp = $c->cabecalhos['content-security-policy'] ?? '';
            self::assertStringContainsString("default-src 'self'", $csp, $caminho);
            self::assertStringNotContainsString('unsafe', $csp, $caminho);
            self::assertSame('nosniff', $c->cabecalhos['x-content-type-options'] ?? null, $caminho);
            self::assertArrayHasKey('referrer-policy', $c->cabecalhos, $caminho);
            self::assertStringContainsString('frame-ancestors', $csp, $caminho);
        }
    }

    private function criarVagas(): void
    {
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => self::dia(-1), 'hora_inicio' => '08:00', 'hora_fim' => '08:15', 'capacidade' => 2]);
    }

    private function entrar(string $perfil): Cliente
    {
        $this->db->executar('DELETE FROM sessoes WHERE funcionario_id IS NOT NULL');
        $this->db->executar("UPDATE funcionarios SET email = CONCAT('antigo-', id, '@siga.test')");
        $id = $this->criarFuncionario($perfil);
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $id, 'posto_id' => $this->posto]);
        $c = $this->cliente(true);
        [$estado, $r] = $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);
        self::assertSame(200, $estado, $c->corpo);
        if (($r['data']['seguinte'] ?? null) !== null) {
            $c->pedir('GET', '/admin/codigo');
            self::assertSame(1, preg_match('~<code[^>]*>([A-Z2-7 ]+)</code>~', $c->corpo, $m), $c->corpo);
            self::assertSame(200, $c->api('admin/auth/codigo', ['codigo' => Totp::codigo(str_replace(' ', '', $m[1]), intdiv(time(), 30))])[0]);
        }

        return $c;
    }
}
