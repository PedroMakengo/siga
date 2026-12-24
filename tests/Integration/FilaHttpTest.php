<?php

declare(strict_types=1);

namespace Tests\Integration;

/** Permissões, âmbito, painel, acompanhamento e concorrência da fila. */
final class FilaHttpTest extends CasoHttp
{
    use ConfiguraPosto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $this->db->executar('UPDATE posto_servicos SET quota_walkin_pct = 100');
        $this->db->executar('UPDATE servicos SET permite_walkin = 1');
    }

    public function testRecepcaoEmiteEOTelemovelAcompanha(): void
    {
        $c = $this->entrar('Recepcionista');
        self::assertSame(200, $c->pedir('GET', '/admin/recepcao')[0]);
        self::assertStringContainsString('Serviço de teste', $c->corpo);
        self::assertSame(302, $this->cliente(true)->pedir('GET', '/admin/recepcao')[0]);
        self::assertSame(403, $c->pedir('GET', '/admin/balcao')[0]);
        self::assertSame(403, $c->api('admin/balcao/chamar-proxima')[0]);

        [$estado, $r] = $c->api('admin/senhas/walkin', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'nome' => 'Rosa Teste']);
        self::assertSame([201, 'Z001'], [$estado, $r['data']['numero'] ?? null], $c->corpo);
        self::assertSame(422, $c->api('admin/senhas/walkin', ['posto_id' => $this->posto])[0]);
        self::assertSame(404, $c->api('admin/checkin/consultar', ['posto_id' => $this->posto, 'codigo' => 'X'])[0]);
        self::assertSame(200, $c->pedir('GET', "/api/v1/admin/recepcao/estado?posto_id={$this->posto}")[0]);

        $telemovel = $this->cliente();
        $caminho = (string) parse_url($r['data']['url'], PHP_URL_PATH);
        self::assertSame(200, $telemovel->pedir('GET', $caminho)[0]);
        self::assertSame('noindex', $telemovel->cabecalhos['x-robots-tag']);
        self::assertStringNotContainsString('Rosa', $telemovel->corpo);
        [, $s] = $telemovel->pedir('GET', "/api/v1{$caminho}");
        self::assertSame(['Z001', 'EM_ESPERA', 0], [$s['data']['numero'], $s['data']['estado'], $s['data']['a_frente']]);
        self::assertSame(404, $telemovel->pedir('GET', '/fila/' . str_repeat('a', 32))[0]);
    }

    public function testSoTrabalhaNosSeusPostos(): void
    {
        $c = $this->entrar('Gestor de estabelecimento', false);
        self::assertSame(200, $c->pedir('GET', '/admin/recepcao')[0]);
        self::assertSame(404, $c->api('admin/senhas/walkin', ['posto_id' => $this->posto, 'servico_id' => $this->servico])[0]);
        self::assertSame(404, $c->api('admin/balcao/abrir', ['balcao_id' => $this->balcoes[0]])[0]);
        self::assertSame(404, $c->pedir('GET', "/api/v1/admin/fila?posto_id={$this->posto}")[0]);
        self::assertSame(404, $c->api("admin/postos/{$this->posto}/painel")[0]);
        self::assertSame(404, $c->api("admin/postos/{$this->posto}/aparelho")[0]);
        self::assertSame(404, $c->pedir('GET', "/api/v1/admin/recepcao/estado?posto_id={$this->posto}")[0]);

        $this->db->executar("UPDATE funcionarios SET email = 'outro@siga.test'");
        $outro = $this->entrar('Recepcionista');
        [, $r] = $outro->api('admin/senhas/walkin', ['posto_id' => $this->posto, 'servico_id' => $this->servico]);
        $id = $outro->pedir('GET', "/api/v1/admin/recepcao/estado?posto_id={$this->posto}")[1]['data']['espera'][0]['id'];
        self::assertSame(200, $outro->pedir('GET', "/api/v1/admin/senhas/{$id}/talao")[0], (string) json_encode($r));
        self::assertSame(404, $c->pedir('GET', "/api/v1/admin/senhas/{$id}/talao")[0]);
        self::assertSame(404, $c->api("admin/senhas/{$id}/prioridade", ['prioritario' => true])[0]);
    }

    public function testAparelhoDeSenhasEPrioridadeConfirmadaNaRecepcao(): void
    {
        $gestor = $this->entrar('Gestor de estabelecimento');
        self::assertSame(200, $gestor->pedir('GET', "/admin/postos/{$this->posto}/aparelho")[0]);
        $caminho = (string) strstr((string) $gestor->api("admin/postos/{$this->posto}/aparelho")[1]['data']['url'], '/aparelho/');
        [$codigo, $token] = explode('?token=', substr($caminho, 10));
        $recepcao = fn (): array => $gestor->pedir('GET', "/api/v1/admin/recepcao/estado?posto_id={$this->posto}")[1]['data'];
        self::assertSame('sem_sinal', $recepcao()['aparelho']);
        $ecra = $this->cliente();
        self::assertSame(200, $ecra->pedir('GET', $caminho)[0]);
        self::assertStringContainsString('Serviço de teste', $ecra->corpo);
        self::assertSame(404, $ecra->pedir('GET', "/aparelho/{$codigo}?token=errado")[0]);
        self::assertSame(404, $ecra->pedir('GET', "/painel/{$codigo}?token={$token}")[0], 'o endereço de um ecrã não abre o outro');
        self::assertSame(404, $ecra->api("aparelho/{$codigo}/senha", ['token' => 'errado', 'servico_id' => $this->servico])[0]);

        self::assertSame(200, $ecra->pedir('GET', "/api/v1/aparelho/{$codigo}/estado?token={$token}")[0]);
        self::assertSame('ligado', $recepcao()['aparelho']);

        [$estado, $r] = $ecra->api("aparelho/{$codigo}/senha", ['token' => $token, 'servico_id' => $this->servico, 'prioridade' => true, 'prioritario' => true]);
        self::assertSame([201, 'Z001', false, true], [$estado, $r['data']['numero'] ?? null, $r['data']['prioritario'] ?? null, $r['data']['pede_prioridade'] ?? null], $ecra->corpo);
        $senha = $recepcao()['espera'][0];
        self::assertSame([false, true], [$senha['prioritario'], $senha['pede_prioridade']]);

        self::assertSame(200, $gestor->api("admin/senhas/{$senha['id']}/prioridade", ['prioritario' => true])[0], $gestor->corpo);
        $senha = $recepcao()['espera'][0];
        self::assertSame([true, false], [$senha['prioritario'], $senha['pede_prioridade']]);

        self::assertSame(200, $gestor->api("admin/postos/{$this->posto}/aparelho", [], 'DELETE')[0]);
        self::assertSame(404, $ecra->pedir('GET', $caminho)[0]);
        self::assertNull($recepcao()['aparelho']);
    }

    public function testBalcaoEPainelComEtag(): void
    {
        $c = $this->entrar('Gestor de estabelecimento');
        self::assertSame(200, $c->pedir('GET', "/admin/postos/{$this->posto}/painel")[0]);
        $url = (string) $c->api("admin/postos/{$this->posto}/painel")[1]['data']['url'];
        $caminho = (string) strstr($url, '/painel/');
        [$codigo, $token] = explode('?token=', substr($caminho, 8));
        $tv = $this->cliente();
        self::assertSame(200, $tv->pedir('GET', $caminho)[0]);
        self::assertSame(404, $tv->pedir('GET', "/painel/{$codigo}")[0]);
        self::assertSame(404, $tv->pedir('GET', "/painel/{$codigo}?token[]=x")[0]);
        $estado = "/api/v1/painel/{$codigo}/estado?token=";
        self::assertSame(404, $tv->pedir('GET', "{$estado}errado")[0]);
        self::assertSame([], $tv->pedir('GET', $estado . $token)[1]['data']['chamadas']);

        $c->api('admin/senhas/walkin', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'nome' => 'Rosa Teste']);
        self::assertSame(201, $c->api('admin/balcao/abrir', ['balcao_id' => $this->balcoes[1]])[0], $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/balcao')[0]);
        self::assertStringNotContainsString('<small>Gestor de estabelecimento</small>', $c->corpo, 'o seu próprio balcão não conta como ocupado');
        self::assertSame('Rosa Teste', $c->api('admin/balcao/chamar-proxima')[1]['data']['actual']['nome']);
        self::assertSame(409, $c->api('admin/balcao/chamar-proxima')[0]);

        [, $r] = $tv->pedir('GET', $estado . $token);
        self::assertSame(['Z001', '2'], [$r['data']['chamadas'][0]['numero'], $r['data']['chamadas'][0]['balcao']]);
        self::assertStringNotContainsString('Rosa', $tv->corpo);
        $tv->fixos = ["If-None-Match: {$tv->cabecalhos['etag']}"];
        self::assertSame(304, $tv->pedir('GET', $estado . $token)[0]);
        self::assertSame('', $tv->corpo);
        $id = (int) $this->db->valor('SELECT id FROM senhas');
        self::assertSame(200, $c->api("admin/senhas/{$id}/rechamar")[0]);
        self::assertSame(200, $tv->pedir('GET', $estado . $token)[0], 'uma nova chamada volta a tocar');
        self::assertSame([true], array_column($tv->pedir('GET', $estado . $token . '&x=1')[1]['data']['chamadas'] ?? [], 'activa'));

        // Quem não aparece sai do destaque, mas continua nas chamadas anteriores.
        $c->api("admin/senhas/{$id}/rechamar");
        self::assertSame(200, $c->api("admin/senhas/{$id}/ausente")[0], $c->corpo);
        [, $r] = $tv->pedir('GET', $estado . $token);
        self::assertSame([['Z001'], [false]], [array_column($r['data']['chamadas'], 'numero'), array_column($r['data']['chamadas'], 'activa')]);

        // Uma senha ainda a chamar vem primeiro, mesmo que outra, já em atendimento, tenha sido chamada depois.
        foreach (['Ana', 'Rui'] as $nome) {
            $c->api('admin/senhas/walkin', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'nome' => $nome]);
        }
        $c->api('admin/balcao/chamar-proxima');
        $this->db->executar("UPDATE senhas SET estado = 'EM_ATENDIMENTO', balcao_id = ?, n_chamadas = 1, ultima_chamada_em = NOW() + INTERVAL 1 MINUTE WHERE numero = 'Z003'", [$this->balcoes[0]]);
        [, $r] = $tv->pedir('GET', $estado . $token);
        self::assertSame(['Z002', 'Z003', 'Z001'], array_column($r['data']['chamadas'], 'numero'));

        self::assertSame(200, $c->api("admin/postos/{$this->posto}/painel", [], 'DELETE')[0]);
        self::assertSame(404, $tv->pedir('GET', $estado . $token)[0]);
    }

    public function testVariasRecepcoesEBalcoesAoMesmoTempo(): void
    {
        $emitidas = $this->aoMesmoTempo(array_fill(0, 4, ['emitir', (string) $this->posto, (string) $this->servico, '5']));
        sort($emitidas);
        // 16 lugares por dia: 4 dos 20 pedidos têm de ser recusados.
        self::assertSame([...array_fill(0, 4, 'QUOTA_ESGOTADA'), ...array_map(static fn (int $n): string => sprintf('Z%03d', $n), range(1, 16))], $emitidas);

        $atendentes = [];
        foreach ($this->balcoes as $n => $balcao) {
            $id = $this->db->inserir('funcionarios', ['nome' => "Atendente {$n}", 'email' => "a{$n}@siga.test", 'senha_hash' => 'x', 'perfil_id' => $this->db->valor("SELECT id FROM perfis WHERE nome = 'Atendente'")]);
            $this->db->inserir('sessoes_balcao', ['funcionario_id' => $id, 'balcao_id' => $balcao, 'inicio' => date('Y-m-d H:i:s')]);
            $atendentes[] = ['atender', (string) $id, '9'];
        }
        $chamadas = $this->aoMesmoTempo($atendentes);
        self::assertSame([], array_diff($chamadas, $emitidas, ['FILA_VAZIA']), implode(', ', $chamadas));
        $chamadas = array_values(array_diff($chamadas, ['FILA_VAZIA']));
        self::assertCount(16, $chamadas);
        self::assertCount(16, array_unique($chamadas));
        self::assertSame(16, (int) $this->db->valor("SELECT COUNT(*) FROM senhas WHERE estado = 'CONCLUIDA'"));
    }

    private function entrar(string $perfil, bool $comPosto = true): Cliente
    {
        $id = $this->criarFuncionario($perfil);
        if ($comPosto) {
            $this->db->inserir('funcionario_postos', ['funcionario_id' => $id, 'posto_id' => $this->posto]);
        }
        $c = $this->cliente(true);
        self::assertSame(200, $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF])[0], $c->corpo);

        return $c;
    }

    /**
     * @param list<list<string>> $processos
     * @return list<string>
     */
    private function aoMesmoTempo(array $processos): array
    {
        $arranque = (string) (microtime(true) + 2.5);
        $abertos = [];
        foreach ($processos as $argumentos) {
            $p = proc_open([PHP_BINARY, dirname(__DIR__) . '/concorrencia_fila.php', $arranque, ...$argumentos], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tubos);
            self::assertIsResource($p);
            $abertos[] = [$p, $tubos[1]];
        }
        $linhas = [];
        foreach ($abertos as [$p, $tubo]) {
            array_push($linhas, ...explode("\n", trim((string) stream_get_contents($tubo))));
            fclose($tubo);
            proc_close($p);
        }

        return array_map(trim(...), $linhas);
    }
}
