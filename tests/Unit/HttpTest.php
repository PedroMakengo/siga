<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\App;
use App\Core\Config;
use App\Core\Container;
use App\Core\Contexto;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;
use App\Middleware\VerificarCsrf;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HttpTest extends TestCase
{
    private TestHandler $logs;

    protected function setUp(): void
    {
        $_SESSION = ['_csrf' => 'token-certo'];
        $this->logs = new TestHandler();
    }

    public function testCaminhoIgnoraAPastaDeInstalacaoEAQuery(): void
    {
        self::assertSame('/marcar', Request::normalizarCaminho('/siga/marcar?posto=3', '/siga'));
        self::assertSame('/', Request::normalizarCaminho('/siga/', '/siga'));
        self::assertSame('/sigaoutra', Request::normalizarCaminho('/sigaoutra', '/siga'));
        self::assertSame('/marcar', Request::normalizarCaminho('/marcar/', ''));
    }

    public function testBackofficeSoApanhaOsCaminhosDoAdmin(): void
    {
        self::assertTrue((new Request('GET', '/admin'))->backoffice());
        self::assertTrue((new Request('GET', '/api/v1/admin/agenda'))->backoffice());
        self::assertFalse((new Request('GET', '/administracao'))->backoffice());
        self::assertFalse((new Request('GET', '/api/v1/marcacoes'))->backoffice());
    }

    public function testRotaComParametro(): void
    {
        $resposta = $this->pedir(new Request('GET', '/api/eco/7'));
        self::assertSame('{"ok":true,"data":{"id":"7"}}', $resposta->corpo);
        self::assertSame('nosniff', $resposta->cabecalhos['X-Content-Type-Options']);
        self::assertStringContainsString("default-src 'self'", $resposta->cabecalhos['Content-Security-Policy']);
    }

    public function testCaminhoDesconhecidoEmJsonNaApiEHtmlNoSite(): void
    {
        $api = $this->pedir(new Request('GET', '/api/nada'));
        self::assertSame(404, $api->estado);
        self::assertSame('NAO_ENCONTRADO', json_decode($api->corpo, true)['erro']['codigo']);

        $site = $this->pedir(new Request('GET', '/nada'));
        self::assertSame(404, $site->estado);
        self::assertStringStartsWith('text/html', $site->cabecalhos['Content-Type']);
    }

    public function testMetodoErradoDizQuaisSaoPermitidos(): void
    {
        $resposta = $this->pedir(new Request('GET', '/api/gravar'));
        self::assertSame(405, $resposta->estado);
        self::assertSame('POST', $resposta->cabecalhos['Allow']);
    }

    public function testPostSemTokenCsrfERecusado(): void
    {
        self::assertSame(419, $this->pedir(new Request('POST', '/api/gravar'))->estado);
        self::assertSame(419, $this->pedir(new Request('POST', '/api/gravar', cabecalhos: ['x-csrf-token' => 'errado']))->estado);
        self::assertSame(419, $this->pedir(new Request('POST', '/api/gravar', corpo: ['_csrf' => ['x']]))->estado);
        self::assertSame(200, $this->pedir(new Request('POST', '/api/gravar', cabecalhos: ['x-csrf-token' => 'token-certo']))->estado);
    }

    public function testSessaoSemTokenNaoAceitaTokenVazio(): void
    {
        $_SESSION = [];
        self::assertSame(419, $this->pedir(new Request('POST', '/api/gravar', cabecalhos: ['x-csrf-token' => '']))->estado);
    }

    public function testJsonInvalidoDa422(): void
    {
        self::assertNull(Request::lerJson('{mau'));
        self::assertNull(Request::lerJson('"texto"'));
        self::assertSame(422, $this->pedir(new Request('POST', '/api/gravar', corpoInvalido: true))->estado);
    }

    public function testErroInternoFicaNoLogENaoNaResposta(): void
    {
        $resposta = $this->pedir(new Request('GET', '/api/rebenta'));
        self::assertSame(500, $resposta->estado);
        self::assertStringNotContainsString('segredo', $resposta->corpo);

        $id = json_decode($resposta->corpo, true)['erro']['detalhes']['id_pedido'];
        self::assertSame($id, $this->logs->getRecords()[0]->context['id_pedido']);
    }

    public function testAtributosEscapamOsValores(): void
    {
        self::assertSame(' title="&quot;&gt;&lt;script&gt;" disabled', atributos(['title' => '"><script>', 'disabled' => true, 'x' => null]));
    }

    public function eco(Request $pedido, string $id): Response
    {
        return Response::sucesso(['id' => $id]);
    }

    public function rebenta(Request $pedido): Response
    {
        throw new RuntimeException('segredo');
    }

    private function pedir(Request $pedido): Response
    {
        $contentor = new Container();
        $contentor->instancia(self::class, $this);
        $contentor->instancia(VerificarCsrf::class, App::contentor()->get(VerificarCsrf::class));

        $router = new Router();
        $router->get('/api/eco/{id:\d+}', [self::class, 'eco']);
        $router->get('/api/rebenta', [self::class, 'rebenta']);
        $router->post('/api/gravar', [self::class, 'gravar'], [VerificarCsrf::class]);

        return (new Kernel(
            $contentor,
            $router,
            App::contentor()->get(Config::class),
            App::contentor()->get(View::class),
            new Logger('teste', [$this->logs]),
            new Contexto(),
        ))->tratar($pedido);
    }

    public function gravar(Request $pedido): Response
    {
        return Response::sucesso(null);
    }
}
