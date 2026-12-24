<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Config;
use App\Core\View;
use App\Modules\Notificacoes\Canais\EmailCanal;
use App\Modules\Notificacoes\Canais\MensagensLocais;
use App\Modules\Notificacoes\Canais\SmsCanal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Os canais verdadeiros, contra servidores a fingir na própria máquina. */
final class CanaisTest extends TestCase
{
    /** @var resource|null */
    private $processo = null;
    private string $ficheiro;

    protected function setUp(): void
    {
        $this->ficheiro = (string) tempnam(sys_get_temp_dir(), 'siga');
    }

    protected function tearDown(): void
    {
        if ($this->processo !== null) {
            proc_terminate($this->processo);
            proc_close($this->processo);
        }
        unlink($this->ficheiro);
        foreach (['MAIL_DRIVER', 'MAIL_HOST', 'MAIL_PORTA', 'MAIL_SEGURANCA', 'SMS_DRIVER', 'SMS_URL', 'SMS_CHAVE', 'SMS_FICHEIRO'] as $nome) {
            putenv($nome);
        }
        putenv('MAIL_DRIVER=log'); // os servidores dos outros testes herdam isto, e não o .env
        putenv('SMS_DRIVER=log');
    }

    public function testEmailComTextoHtmlEAnexos(): void
    {
        $porta = self::portaLivre();
        $this->arrancar([PHP_BINARY, self::servidor('smtp.php'), $porta, $this->ficheiro]);
        usleep(500_000);
        $config = $this->config(['MAIL_DRIVER' => 'smtp', 'MAIL_HOST' => '127.0.0.1', 'MAIL_PORTA' => $porta, 'MAIL_SEGURANCA' => '']);
        (new EmailCanal($config, App::contentor()->get(View::class), new MensagensLocais($config)))->enviar(
            'ana@siga.test',
            'Marcação confirmada',
            "Olá <b>Ana</b>.\nhttps://siga.test/x?a=1&b=2",
            ['A.pdf' => ['application/pdf', '%PDF-teste'], 'A.ics' => ['text/calendar', 'BEGIN:VCALENDAR']],
        );

        $email = (string) file_get_contents($this->ficheiro);
        $texto = quoted_printable_decode($email) . implode('', array_map(base64_decode(...), preg_split('/\R\R/', $email) ?: []));
        self::assertStringContainsString('To: ana@siga.test', $email);
        self::assertStringContainsString('filename=A.pdf', $email);
        self::assertStringContainsString(base64_encode('%PDF-teste'), $email);
        self::assertStringContainsString('filename=A.ics', $email);
        self::assertStringContainsString('Olá &lt;b&gt;Ana&lt;/b&gt;', $texto);
        self::assertStringContainsString('href="https://siga.test/x?a=1&amp;b=2"', $texto);
    }

    /** Os endereços .test não existem: com o envio ligado, ficam à vista e não voltam como erro. */
    public function testSoOSmtpSaiMesmo(): void
    {
        foreach (['smtp' => true, 'log' => false] as $driver => $sai) {
            $config = $this->config(['MAIL_DRIVER' => $driver]);
            self::assertSame($sai, (new EmailCanal($config, App::contentor()->get(View::class), new MensagensLocais($config)))->saiMesmo());
        }
    }

    public function testSmsPorHttp(): void
    {
        putenv("SMS_FICHEIRO={$this->ficheiro}");
        $porta = self::portaLivre();
        $this->arrancar([PHP_BINARY, '-S', "127.0.0.1:{$porta}", self::servidor('sms.php')]);
        usleep(700_000);
        $config = $this->config(['SMS_DRIVER' => 'http', 'SMS_URL' => "http://127.0.0.1:{$porta}/", 'SMS_CHAVE' => 'segredo']);
        $sms = new SmsCanal($config, new MensagensLocais($config));

        $sms->enviar('+244923000001', '', 'SIGA: Ola');
        self::assertSame(
            ['chave' => 'Bearer segredo', 'corpo' => ['to' => '+244923000001', 'from' => 'SIGA', 'message' => 'SIGA: Ola']],
            json_decode((string) file_get_contents($this->ficheiro), true),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('402: sem saldo');
        $sms->enviar('000', '', 'x');
    }

    public function testASimulacaoSoFuncionaEmLocal(): void
    {
        $config = $this->config(['APP_ENV' => 'production']);
        putenv('APP_ENV=testing');
        $this->expectException(RuntimeException::class);
        (new SmsCanal($config, new MensagensLocais($config)))->enviar('1', '', 'x');
    }

    /** @param array<string, string> $env */
    private function config(array $env): Config
    {
        foreach ($env as $nome => $valor) {
            putenv("{$nome}={$valor}");
        }

        return Config::carregar(dirname(__DIR__, 2) . '/config');
    }

    /** @param list<string> $comando */
    private function arrancar(array $comando): void
    {
        $nada = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        $p = proc_open($comando, [1 => $nada, 2 => $nada], $tubos);
        self::assertIsResource($p);
        $this->processo = $p;
    }

    private static function servidor(string $nome): string
    {
        return dirname(__DIR__) . "/servidores/{$nome}";
    }

    private static function portaLivre(): string
    {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $porta = substr((string) strrchr((string) stream_socket_get_name($s, false), ':'), 1);
        fclose($s);

        return $porta;
    }
}
