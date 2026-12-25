<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Services\UtenteService;
use App\Modules\Auth\Services\AnonimizacaoService;
use App\Modules\Marcacao\Services\AvaliacaoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Gestão de utentes (RF-63), avaliação (RF-19) e protecção de dados (SDD 11 §11.4). */
final class UtentesTest extends CasoComBase
{
    use ConfiguraPosto;

    private Ambito $global;
    private Ambito $daqui;
    private Ambito $doOutro;
    private int $rosa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarPosto();
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->daqui = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto]]);
        $this->doOutro = Ambito::de(['ambito' => 'POSTO', 'postos' => [$this->posto + 1000]]);
        $this->rosa = $this->utente('Rosa Múcua', 1);
    }

    public function testPesquisaPeloQueAPessoaDiz(): void
    {
        $this->utente('Outro 100% Nome', 2);
        self::assertNull($this->utentes()->pesquisar([], $this->global));
        self::assertNull($this->utentes()->pesquisar(['q' => 'ro'], $this->global));
        foreach (['rosa', 'mucua', '00999999 1LA04', 'rosa1@', '923 999 991', '+244923999991'] as $q) {
            self::assertSame([$this->rosa], array_map(intval(...), array_column($this->utentes()->pesquisar(['q' => $q], $this->global)->linhas, 'id')), $q);
        }
        self::assertCount(1, $this->utentes()->pesquisar(['q' => '00%'], $this->global)->linhas, 'o % não é um curinga');
        self::assertCount(0, $this->utentes()->pesquisar(['estado' => 'suspensos'], $this->global)->linhas);
        $this->db->actualizar('utentes', $this->rosa, ['suspenso_ate' => date('Y-m-d H:i:s', time() + 3600)]);
        self::assertCount(1, $this->utentes()->pesquisar(['estado' => 'suspensos'], $this->global)->linhas);
    }

    public function testGestorSoVeQuemMarcouNosSeusPostos(): void
    {
        self::assertCount(0, $this->utentes()->pesquisar(['q' => 'rosa'], $this->daqui)->linhas);
        $this->atendida(1);
        self::assertCount(1, $this->utentes()->pesquisar(['q' => 'rosa'], $this->daqui)->linhas);
        self::assertCount(1, $this->utentes()->ficha($this->rosa, $this->daqui)['marcacoes']);
        self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM auditoria WHERE accao = 'utente.ficha_vista'"));
        foreach (['ficha', 'reenviarVerificacao'] as $metodo) {
            try {
                $this->utentes()->{$metodo}($this->rosa, $this->doOutro);
                self::fail('Não pode ver utentes de outros postos.');
            } catch (NaoEncontrado) {
            }
        }
        $this->expectException(NaoEncontrado::class);
        $this->utentes()->bloquear($this->rosa, ['motivo' => 'Teste'], $this->doOutro);
    }

    public function testBloquearTerminaAsSessoes(): void
    {
        $this->sessao();
        try {
            $this->utentes()->bloquear($this->rosa, [], $this->global);
            self::fail('O motivo é obrigatório.');
        } catch (ErroValidacao) {
        }
        $this->utentes()->bloquear($this->rosa, ['motivo' => 'Documento falso'], $this->global);
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM sessoes WHERE utente_id = ? AND terminada_em IS NULL', [$this->rosa]));
        self::assertSame('Documento falso', $this->utentes()->ficha($this->rosa, $this->global)['motivo_bloqueio']);
        $this->recusa('ESTADO_INVALIDO', fn () => $this->utentes()->bloquear($this->rosa, ['motivo' => 'Outra vez'], $this->global));
        $this->utentes()->desbloquear($this->rosa, ['motivo' => 'Engano'], $this->global);
        self::assertSame('ACTIVO', $this->db->valor('SELECT estado FROM utentes WHERE id = ?', [$this->rosa]));
    }

    public function testAvaliacaoUmaVezESoDoProprio(): void
    {
        $id = $this->atendida(1);
        $a = $this->avaliacoes();
        foreach ([['nota' => '0'], ['nota' => '6'], ['nota' => ''], ['nota' => '4', 'comentario' => str_repeat('x', 501)]] as $mau) {
            try {
                $a->avaliar($this->rosa, $id, $mau);
                self::fail('Devia recusar.');
            } catch (ErroValidacao) {
            }
        }
        $a->avaliar($this->rosa, $id, ['nota' => '4', 'comentario' => 'Rápido']);
        $this->recusa('JA_AVALIADA', fn () => $a->avaliar($this->rosa, $id, ['nota' => '5']));
        self::assertSame(1, (int) $this->db->valor('SELECT COUNT(*) FROM avaliacoes'));
        $this->recusa('AVALIACAO_FECHADA', fn () => $a->avaliar($this->rosa, $this->atendida(AvaliacaoService::DIAS + 1), ['nota' => '5']));
        $this->recusa('AVALIACAO_FECHADA', fn () => $a->avaliar($this->rosa, $this->atendida(1, 'FALTOU'), ['nota' => '1']));
        $this->expectException(NaoEncontrado::class);
        $a->avaliar($this->utente('Outra', 2), $id, ['nota' => '1']);
    }

    public function testPedidoDeAvaliacaoUmaHoraDepois(): void
    {
        $id = $this->atendida(0);
        $senha = $this->senha($id, 'NOW() - INTERVAL 30 MINUTE');
        self::assertSame(0, $this->avaliacoes()->pedir());
        $this->db->executar('UPDATE senhas SET fim_atendimento_em = NOW() - INTERVAL 61 MINUTE WHERE id = ?', [$senha]);
        self::assertSame(1, $this->avaliacoes()->pedir());
        self::assertSame(0, $this->avaliacoes()->pedir(), 'só uma vez');
        $corpo = (string) $this->db->valor("SELECT corpo FROM notificacoes WHERE modelo_chave = 'avaliacao_pedido' AND canal = 'EMAIL'");
        self::assertStringContainsString("/conta/marcacoes/{$id}", $corpo);
        self::assertStringNotContainsString('{{', $corpo);
    }

    public function testEliminarRetiraTodosOsDadosPessoais(): void
    {
        $id = $this->atendida(1);
        $this->avaliacoes()->avaliar($this->rosa, $id, ['nota' => '4', 'comentario' => 'Sou a Rosa']);
        $senha = $this->senha($id, 'NOW()', 'Rosa Múcua');
        $this->sessao();
        $s = App::contentor()->get(AnonimizacaoService::class);

        $dados = $s->exportar($this->rosa);
        self::assertSame(['Rosa Múcua', 1, 4], [$dados['conta']['nome_completo'], count($dados['marcacoes']), (int) $dados['marcacoes'][0]['avaliacao']]);
        self::assertStringNotContainsString('hash', (string) json_encode($dados));

        $porAtender = $this->atendida(-3, 'CONFIRMADA');
        $this->recusa('TEM_MARCACOES', fn () => $s->eliminar($this->rosa));
        $this->db->executar("UPDATE marcacoes SET estado = 'CANCELADA' WHERE id = ?", [$porAtender]);
        try {
            $this->utentes()->anonimizar($this->rosa, ['motivo' => 'Pedido da pessoa'], $this->daqui);
            self::fail('Só com acesso a todos os postos.');
        } catch (NaoEncontrado | ErroDominio) {
        }
        $this->utentes()->anonimizar($this->rosa, ['motivo' => 'Pedido da pessoa'], $this->global);

        // Em nenhuma tabela pode ficar o nome, o documento ou os contactos.
        foreach (['utentes', 'marcacoes', 'senhas', 'avaliacoes', 'notificacoes', 'auditoria', 'sessoes', 'tokens'] as $tabela) {
            $tudo = (string) json_encode($this->db->linhas("SELECT * FROM {$tabela}"), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            foreach (['Rosa', '009999991LA041', 'rosa1@', '923999991'] as $dado) {
                self::assertStringNotContainsString($dado, $tudo, $tabela);
            }
        }
        self::assertSame(4, (int) $this->db->valor('SELECT nota FROM avaliacoes'), 'a contagem mantém-se');
        self::assertSame($senha, (int) $this->db->valor('SELECT id FROM senhas WHERE marcacao_id = ?', [$id]));
        self::assertCount(0, $this->utentes()->pesquisar(['q' => 'eliminad'], $this->global)->linhas);
        // O documento fica livre para uma conta nova.
        self::assertGreaterThan($this->rosa, $this->utente('Rosa Múcua', 1));
        $this->expectException(NaoEncontrado::class);
        $s->eliminar($this->rosa);
    }

    public function testRetencao(): void
    {
        $antiga = $this->atendida(800);
        // Uma reserva que expirou antes de a pessoa juntar o documento também tem o nome.
        $this->db->executar("UPDATE marcacoes SET documento_snapshot = '' WHERE id = ?", [$antiga]);
        $recente = $this->atendida(30);
        $s = App::contentor()->get(AnonimizacaoService::class);
        self::assertSame(1, $s->aplicarRetencao());
        self::assertSame(0, $s->aplicarRetencao());
        self::assertSame(['', 'Rosa Múcua'], [$this->db->valor('SELECT documento_snapshot FROM marcacoes WHERE id = ?', [$antiga]), $this->db->valor('SELECT nome_snapshot FROM marcacoes WHERE id = ?', [$recente])]);
        self::assertSame(t('conta.eliminada_nome'), $this->db->valor('SELECT nome_snapshot FROM marcacoes WHERE id = ?', [$antiga]));
        self::assertSame('CONCLUIDA', $this->db->valor('SELECT estado FROM marcacoes WHERE id = ?', [$antiga]));
    }

    private function utente(string $nome, int $n): int
    {
        return $this->db->inserir('utentes', ['nome_completo' => $nome, 'tipo_documento_id' => 1, 'numero_documento' => "00999999{$n}LA041", 'data_nascimento' => '1990-01-01',
            'email' => strtolower(explode(' ', $nome)[0]) . "{$n}@siga.test", 'telemovel' => "+24492399999{$n}", 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01', 'email_verificado_em' => '2026-01-01']);
    }

    private function atendida(int $haDias, string $estado = 'CONCLUIDA'): int
    {
        static $n = 0;
        $dia = date('Y-m-d', (int) strtotime(-$haDias . ' days'));
        $n++;
        $this->db->inserir('vagas', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'data' => $dia, 'hora_inicio' => $hora = sprintf('%02d:%02d', 8 + intdiv($n, 60), $n % 60), 'hora_fim' => '23:00', 'capacidade' => 1]);
        $id = $this->marcar($this->rosa, $dia, $hora, $estado);
        $this->db->actualizar('marcacoes', $id, ['nome_snapshot' => 'Rosa Múcua', 'documento_snapshot' => '009999991LA041', 'observacoes' => 'Rosa usa cadeira de rodas']);

        return $id;
    }

    private function senha(int $marcacao, string $fim, ?string $nome = null): int
    {
        $this->db->executar("INSERT INTO senhas (posto_id, servico_id, data, numero, token, sequencia, tipo, estado, marcacao_id, nome_walkin, emitida_em, ordem_em, fim_atendimento_em)
            VALUES (?, ?, CURDATE(), 'Z001', ?, 1, 'MARCACAO', 'CONCLUIDA', ?, ?, NOW(), NOW(), {$fim})", [$this->posto, $this->servico, bin2hex(random_bytes(16)), $marcacao, $nome]);

        return (int) $this->db->pdo()->lastInsertId();
    }

    private function sessao(): void
    {
        $this->db->executar("INSERT INTO sessoes (utente_id, token_hash, ip, user_agent, expira_em) VALUES (?, ?, INET6_ATON('127.0.0.1'), 'x', NOW() + INTERVAL 1 DAY)", [$this->rosa, bin2hex(random_bytes(32))]);
    }

    private function utentes(): UtenteService
    {
        return App::contentor()->get(UtenteService::class);
    }

    private function avaliacoes(): AvaliacaoService
    {
        return App::contentor()->get(AvaliacaoService::class);
    }

    /** @param callable(): mixed $accao */
    private function recusa(string $codigo, callable $accao): void
    {
        try {
            $this->db->simular($accao);
            self::fail("Devia dar {$codigo}.");
        } catch (ErroDominio $erro) {
            self::assertSame($codigo, $erro->codigo);
        }
    }
}
