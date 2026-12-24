<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Config;
use App\Core\Migrator;
use App\Modules\Notificacoes\Services\ModeloService;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Sms;
use PHPUnit\Framework\Attributes\DataProvider;

/** Modelos de email e SMS editáveis (RF-65). */
final class ModelosTest extends CasoComBase
{
    public function testTodosOsOriginaisSaoValidosETemExemplo(): void
    {
        $modelos = array_merge(...array_values($this->modelos()->listar()));
        $textos = require dirname(__DIR__, 2) . '/lang/pt.php';
        $total = 0;
        foreach ((array) App::contentor()->get(Config::class)->get('modelos') as $chave => $def) {
            $total += count(array_intersect(['EMAIL', 'SMS'], array_keys($def)));
            foreach (["modelo.{$chave}", "modelo.{$chave}_quando", ...array_map(static fn (string $v): string => "modelo.var_{$v}", $def['variaveis'])] as $texto) {
                self::assertArrayHasKey($texto, $textos);
            }
        }
        self::assertCount($total, $modelos);

        foreach ($modelos as $m) {
            self::assertFalse($m['alterado'], $m['chave']);
            $this->modelos()->guardar($m['id'], ['assunto' => $m['assunto'], 'corpo' => str_replace("\n", "\r\n", $m['corpo']), 'activo' => 'on']);
            $exemplo = $this->modelos()->previsualizar($m['id'], ['assunto' => $m['assunto'], 'corpo' => implode(' ', array_map(static fn (string $v): string => '{{' . $v . '}}', $m['variaveis']))]);
            self::assertStringNotContainsString('{{', $exemplo['assunto'] . $exemplo['corpo'], "{$m['chave']}: falta um exemplo");
            if ($m['canal'] === 'SMS') {
                $guardado = $this->modelos()->previsualizar($m['id']);
                self::assertSame('', $guardado['aviso'], "{$m['chave']} tem acentos");
                self::assertLessThanOrEqual(155, Sms::contar(str_replace((string) App::contentor()->get(Config::class)->get('app.url'), 'https://marcacoes.exemplo.ao', $guardado['corpo']))['caracteres'], "{$m['chave']}: tem de caber em 1 SMS, com folga para nomes compridos");
            }
        }
        self::assertSame(0, $this->auditados('modelo.alterado'), 'guardar o mesmo texto não é uma alteração');
    }

    public function testOTextoNovoValeParaAsProximasMensagens(): void
    {
        $id = $this->id('avaliacao_pedido', 'EMAIL');
        $this->enfileirar('avaliacao_pedido', ['nome' => 'Ana {{posto}}', 'posto' => 'Kilamba']);
        $this->modelos()->guardar($id, ['assunto' => "Olá\n{{ nome }}", 'corpo' => 'Foi atendido em {{posto}}, {{nome}}?', 'activo' => 'on']);
        $this->enfileirar('avaliacao_pedido', ['nome' => 'Ana {{posto}}', 'posto' => 'Kilamba']);

        $fila = $this->db->linhas("SELECT assunto, corpo FROM notificacoes WHERE modelo_chave = 'avaliacao_pedido' ORDER BY id");
        self::assertSame('Como correu o atendimento?', $fila[0]['assunto']);
        self::assertSame(['assunto' => 'Olá Ana {{posto}}', 'corpo' => 'Foi atendido em Kilamba, Ana {{posto}}?'], $fila[1], 'o que vem nos dados não é trocado outra vez');
        self::assertTrue($this->modelos()->obter($id)['alterado']);

        $this->modelos()->guardar($id, ['assunto' => 'A', 'corpo' => 'B']);
        $this->enfileirar('avaliacao_pedido', []);
        self::assertCount(2, $this->db->linhas("SELECT id FROM notificacoes WHERE modelo_chave = 'avaliacao_pedido'"), 'desligada, não é enviada');

        $this->modelos()->repor($id);
        $modelo = $this->modelos()->obter($id);
        self::assertFalse($modelo['alterado']);
        self::assertSame(0, $modelo['activo'], 'repor o texto não volta a ligar');
        self::assertSame(2, $this->auditados('modelo.alterado'));
        $antes = json_decode((string) $this->db->valor("SELECT dados_antes FROM auditoria WHERE accao = 'modelo.reposto'"), true);
        self::assertEquals(['assunto' => 'A', 'corpo' => 'B'], $antes);
    }

    /** @param array<string, string> $dados */
    #[DataProvider('errados')]
    public function testRecusaTextosQueNaoFuncionam(string $chave, string $canal, array $dados, string $campo): void
    {
        $id = $this->id($chave, $canal);
        $antes = $this->modelos()->obter($id);
        try {
            $this->modelos()->guardar($id, $dados + ['assunto' => 'Assunto', 'corpo' => 'Texto {{link}}', 'activo' => 'on']);
            self::fail('Devia recusar.');
        } catch (ErroValidacao $erro) {
            self::assertSame([$campo], array_keys($erro->campos));
        }
        self::assertSame($antes, $this->modelos()->obter($id));
    }

    /** @return array<string, array{string, string, array<string, mixed>, string}> */
    public static function errados(): array
    {
        return [
            'variável de outra mensagem' => ['conta_verificar_email', 'EMAIL', ['corpo' => '{{link}} {{senha}}'], 'corpo'],
            'variável mal escrita' => ['conta_verificar_email', 'EMAIL', ['corpo' => '{{link}} {{nomé}}'], 'corpo'],
            'sem o link' => ['conta_verificar_email', 'EMAIL', ['corpo' => 'Olá, {{nome}}'], 'corpo'],
            'chaveta a menos' => ['conta_verificar_email', 'EMAIL', ['corpo' => '{{link}} {nome}}'], 'corpo'],
            'variável vazia' => ['conta_verificar_email', 'EMAIL', ['corpo' => '{{link}} {{}}'], 'corpo'],
            'link no assunto' => ['conta_verificar_email', 'EMAIL', ['assunto' => 'Abra {{link}}'], 'assunto'],
            'assunto vazio' => ['conta_verificar_email', 'EMAIL', ['assunto' => '  '], 'assunto'],
            'assunto comprido' => ['conta_verificar_email', 'EMAIL', ['assunto' => str_repeat('ã', 151)], 'assunto'],
            'texto que não é texto' => ['conta_verificar_email', 'EMAIL', ['corpo' => ['{{link}}']], 'corpo'],
            'SMS comprido' => ['conta_otp', 'SMS', ['corpo' => '{{codigo}}' . str_repeat('a', 471)], 'corpo'],
            'SMS sem o código' => ['conta_otp', 'SMS', ['corpo' => 'Olá'], 'corpo'],
        ];
    }

    public function testAMigracaoSoEncurtaOsSmsQueNinguemEditou(): void
    {
        $instrucoes = Migrator::separar((string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/014_sms_curtos.sql'));
        self::assertCount(5, $instrucoes);
        $depoisDessa = array_filter(Migrator::separar((string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/018_tipos_de_estabelecimento.sql')), static fn (string $sql): bool => str_starts_with($sql, 'UPDATE modelos'));
        self::assertCount(13, $depoisDessa);
        foreach ($instrucoes as $sql) {
            self::assertSame(1, preg_match("/corpo = '(.+)'\\s+WHERE chave = '(\\w+)' .+ = '(.+)'$/", $sql, $m));
            $id = $this->id($m[2], 'SMS');
            foreach ([$m[3] => $m[1], str_replace('Marcacao', 'Marcação', $m[3]) . '!' => null, mb_strtoupper($m[3]) => null] as $antes => $depois) {
                $this->db->actualizar('modelos_notificacao', $id, ['corpo' => $antes]);
                $this->db->executar($sql);
                self::assertSame($depois ?? $antes, $this->modelos()->obter($id)['corpo']);
            }
            $this->db->actualizar('modelos_notificacao', $id, ['corpo' => $m[1]]);
            array_map($this->db->executar(...), $depoisDessa);
            self::assertFalse($this->modelos()->obter($id)['alterado'], 'igual ao de config/modelos.php');
        }
    }

    public function testUmaMensagemEssencialNaoSeDesliga(): void
    {
        $id = $this->id('conta_otp', 'SMS');
        $this->modelos()->guardar($id, ['corpo' => 'Codigo {{codigo}}', 'activo' => '']);
        self::assertSame(1, $this->modelos()->obter($id)['activo']);
    }

    public function testOTesteVaiSoParaQuemOPede(): void
    {
        $perfil = $this->db->valor("SELECT id FROM perfis WHERE nome = 'Administrador'");
        $eu = $this->db->inserir('funcionarios', ['nome' => 'Eu', 'email' => 'eu@siga.test', 'senha_hash' => 'x', 'perfil_id' => $perfil]);
        $email = $this->id('marcacao_falta', 'EMAIL');
        self::assertSame('eu@siga.test', $this->modelos()->testar($email, ['assunto' => 'Faltou, {{nome}}', 'corpo' => '{{faltas}} faltas'], $eu));
        self::assertSame([['canal' => 'EMAIL', 'destino' => 'eu@siga.test', 'assunto' => '[Teste] Faltou, Domingas Kiala', 'corpo' => '3 faltas']],
            $this->db->linhas("SELECT canal, destino, assunto, corpo FROM notificacoes WHERE modelo_chave = 'teste'"));
        self::assertFalse($this->modelos()->obter($email)['alterado'], 'testar não guarda');
        self::assertSame(['enviadas' => 1, 'falhadas' => 0], App::contentor()->get(NotificacaoService::class)->enviarPendentes());

        $sms = $this->id('marcacao_lembrete', 'SMS');
        try {
            $this->modelos()->testar($sms, ['corpo' => 'Ate ja'], $eu);
            self::fail('Sem telemóvel, não há para onde enviar.');
        } catch (ErroValidacao $erro) {
            self::assertSame(t('modelo.sem_telemovel'), $erro->getMessage());
        }
        $this->db->actualizar('funcionarios', $eu, ['telemovel' => '+244923000111']);
        for ($i = 0; $i < 9; $i++) {
            self::assertSame('+244923000111', $this->modelos()->testar($sms, ['corpo' => 'Ate ja'], $eu));
        }
        try {
            $this->modelos()->testar($sms, ['corpo' => 'Ate ja'], $eu);
            self::fail('Cada SMS custa dinheiro: tem de haver um limite.');
        } catch (ErroDominio $erro) {
            self::assertSame('MUITOS_PEDIDOS', $erro->codigo);
        }
    }

    public function testModeloQueNaoExisteOuJaNaoSeUsa(): void
    {
        $velho = $this->db->inserir('modelos_notificacao', ['chave' => 'antigo', 'canal' => 'SMS', 'corpo' => 'x']);
        self::assertNotContains($velho, array_column(array_merge(...array_values($this->modelos()->listar())), 'id'));
        foreach ([0, $velho] as $id) {
            try {
                $this->modelos()->obter($id);
                self::fail('Devia dar 404.');
            } catch (NaoEncontrado) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function modelos(): ModeloService
    {
        return App::contentor()->get(ModeloService::class);
    }

    private function id(string $chave, string $canal): int
    {
        return (int) $this->db->valor('SELECT id FROM modelos_notificacao WHERE chave = ? AND canal = ?', [$chave, $canal]);
    }

    /** @param array<string, string> $variaveis */
    private function enfileirar(string $chave, array $variaveis): void
    {
        App::contentor()->get(NotificacaoService::class)->enfileirar($chave, 'EMAIL', 'ana@siga.test', $variaveis);
    }

    private function auditados(string $accao): int
    {
        return (int) $this->db->valor('SELECT COUNT(*) FROM auditoria WHERE accao = ?', [$accao]);
    }
}
