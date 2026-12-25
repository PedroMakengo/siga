<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Shared\Senha;

/** Testes contra um servidor verdadeiro, com cookies, sessões e CSRF. Os dados são confirmados e apagados no fim. */
abstract class CasoHttp extends CasoComBase
{
    protected const SENHA = 'cadeira7azul';
    protected const SENHA_STAFF = 'janela-verde-2093';

    /** @var resource|null */
    private static $servidor = null;
    private static string $url;
    private static string $avisos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->pdo()->rollBack(); // o servidor usa outra ligação: tem de ver os dados
        self::arrancarServidor();
        $this->limpar();
    }

    protected function tearDown(): void
    {
        $this->limpar();
        parent::tearDown();
        // Uma página com um aviso do PHP responde 200 na mesma, mas está estragada.
        preg_match_all('/PHP (?:Warning|Notice|Deprecated|Fatal error).*/', (string) file_get_contents(self::$avisos), $avisos);
        file_put_contents(self::$avisos, '');
        self::assertSame([], array_values(array_unique($avisos[0])));
    }

    public static function tearDownAfterClass(): void
    {
        self::$pronta = false; // o limpar() também apaga os postos e serviços de demonstração
        if (self::$servidor !== null) {
            proc_terminate(self::$servidor);
            proc_close(self::$servidor);
            unlink(self::$avisos);
            self::$servidor = null;
        }
    }

    protected function cliente(bool $backoffice = false): Cliente
    {
        return new Cliente(self::$url, $backoffice);
    }

    /** Os campos do registo e, para o perfil e o posto, os da identificação. @return array<string, mixed> */
    protected static function registo(int $n = 1): array
    {
        return [
            'nome_completo' => "Utente Número {$n}",
            'tipo_documento_id' => 1,
            'numero_documento' => "00000000{$n}LA04{$n}",
            'data_nascimento' => '1990-05-20',
            'email' => "utente{$n}@siga.test",
            'telemovel' => "92300000{$n}",
            'senha' => self::SENHA,
            'aceita_termos' => 'on',
        ];
    }

    /** O registo não pede o documento: aqui fica como se já o tivesse juntado. */
    protected function comDocumento(int $n = 1): void
    {
        $dados = self::registo($n);
        $this->db->executar('UPDATE utentes SET tipo_documento_id = ?, numero_documento = ?, data_nascimento = ? WHERE email = ?',
            [$dados['tipo_documento_id'], $dados['numero_documento'], $dados['data_nascimento'], $dados['email']]);
    }

    /** Conta criada, com documento e com sessão iniciada. */
    protected function utente(int $n = 1): Cliente
    {
        $cliente = $this->cliente();
        self::assertSame(201, $cliente->api('auth/registo', self::registo($n))[0], $cliente->corpo);
        $this->comDocumento($n);
        self::assertSame(200, $this->login($cliente, $n)[0], $cliente->corpo);

        return $cliente;
    }

    /** @return array{int, array<string, mixed>|null} */
    protected function login(Cliente $cliente, int $n = 1, string $senha = self::SENHA, bool $lembrar = false): array
    {
        return $cliente->api('auth/login', ['email' => "utente{$n}@siga.test", 'senha' => $senha] + ($lembrar ? ['lembrar' => 'on'] : []));
    }

    protected function criarFuncionario(string $perfil, bool $deveMudar = false): int
    {
        $this->db->executar(
            'INSERT INTO funcionarios (nome, email, perfil_id, senha_hash, deve_mudar_senha)
             SELECT ?, ?, id, ?, ? FROM perfis WHERE nome = ?',
            [$perfil, 'staff@siga.test', Senha::hash(self::SENHA_STAFF), (int) $deveMudar, $perfil],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** Último link ou código enviado, lido da fila de notificações. */
    protected function ultimaMensagem(string $modelo, string $padrao): string
    {
        $corpo = (string) $this->db->valor('SELECT corpo FROM notificacoes WHERE modelo_chave = ? ORDER BY id DESC LIMIT 1', [$modelo]);
        self::assertSame(1, preg_match($padrao, $corpo, $c), "Mensagem inesperada: {$corpo}");

        return $c[1];
    }

    private function limpar(): void
    {
        foreach (['metricas_diarias', 'metricas_esperas', 'metricas_horas', 'metricas_funcionarios', 'procura_nao_satisfeita', 'exportacoes', 'avaliacoes', 'tokens', 'sessoes', 'notificacoes', 'auditoria', 'limites_pedidos', 'marcacao_historico', 'senhas', 'sequencias_senha', 'sessoes_balcao', 'marcacoes', 'dependentes', 'vagas', 'bloqueios', 'horarios_profissional', 'profissional_servicos', 'profissionais', 'utentes', 'funcionario_postos', 'funcionario_balcoes', 'funcionarios',
            'balcao_servicos', 'balcoes', 'posto_servicos', 'horarios_posto', 'postos', 'servicos', 'categorias_servico', 'entidades'] as $tabela) {
            $this->db->executar("DELETE FROM {$tabela}");
        }
        $this->db->executar('DELETE FROM parametros WHERE posto_id <> 0');
    }

    private static function arrancarServidor(): void
    {
        if (self::$servidor !== null) {
            return;
        }
        $livre = stream_socket_server('tcp://127.0.0.1:0');
        $endereco = (string) stream_socket_get_name($livre, false);
        fclose($livre);

        self::$url = "http://{$endereco}";
        $raiz = dirname(__DIR__, 2);
        $nada = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        self::$avisos = (string) tempnam(sys_get_temp_dir(), 'siga');
        $anterior = (string) getenv('APP_URL');
        putenv('APP_URL=' . self::$url);
        $processo = proc_open(
            [PHP_BINARY, '-d', 'log_errors=1', '-d', 'error_log=', '-S', $endereco, '-t', "{$raiz}/public", "{$raiz}/public/index.php"],
            [1 => $nada, 2 => ['file', self::$avisos, 'a']],
            $tubos,
            $raiz,
        );
        putenv("APP_URL={$anterior}");
        self::assertIsResource($processo);
        self::$servidor = $processo;

        for ($i = 0; $i < 50; $i++) {
            $ligacao = @stream_socket_client("tcp://{$endereco}", $codigo, $erro, 0.2);
            if ($ligacao !== false) {
                fclose($ligacao);

                return;
            }
            usleep(100_000);
        }
        self::fail('O servidor de testes não arrancou.');
    }
}
