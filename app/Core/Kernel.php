<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use Psr\Log\LoggerInterface;
use Throwable;

/** Recebe o pedido, passa-o pelos middlewares e devolve sempre uma resposta. */
final class Kernel
{
    public function __construct(
        private readonly Container $contentor,
        private readonly Router $router,
        private readonly Config $config,
        private readonly View $view,
        private readonly LoggerInterface $log,
        private readonly Contexto $contexto,
    ) {
    }

    public function tratar(Request $pedido): Response
    {
        $this->contexto->pedido($pedido);
        try {
            if ($pedido->corpoInvalido) {
                throw new ErroValidacao([], t('erro.json'));
            }

            $metodo = $pedido->metodo === 'HEAD' ? 'GET' : $pedido->metodo;
            $rota = $this->router->resolver($metodo, $pedido->caminho);
            [$classe, $accao] = $rota['accao'];

            $seguinte = fn (Request $p): Response => $this->contentor->get($classe)->{$accao}($p, ...$rota['parametros']);
            foreach (array_reverse($rota['middleware']) as $middleware) {
                $proximo = $seguinte;
                $argumentos = (array) $middleware;
                $nome = array_shift($argumentos);
                $seguinte = fn (Request $p): Response => $this->contentor->get($nome)->tratar($p, $proximo, ...$argumentos);
            }

            $resposta = $seguinte($pedido);
        } catch (ErroDominio $erro) {
            $resposta = $this->respostaDominio($pedido, $erro);
        } catch (Throwable $erro) {
            $resposta = $this->respostaInterna($pedido, $erro);
        }

        return $resposta->comCabecalhos($this->cabecalhosSeguranca());
    }

    private function respostaDominio(Request $pedido, ErroDominio $erro): Response
    {
        $campos = $erro instanceof ErroValidacao && $erro->campos !== [] ? $erro->campos : null;
        $resposta = $pedido->api()
            ? Response::erro($erro->codigo, $erro->getMessage(), $erro->http, $erro->detalhes, $campos)
            : $this->paginaErro($erro->http, $erro->getMessage());

        return $resposta->comCabecalhos($erro->cabecalhos);
    }

    private function respostaInterna(Request $pedido, Throwable $erro): Response
    {
        $id = bin2hex(random_bytes(6));
        $this->log->error($erro->getMessage(), [
            'id_pedido' => $id,
            'metodo' => $pedido->metodo,
            'caminho' => $pedido->caminho,
            'tipo' => $erro::class,
            'origem' => $erro->getFile() . ':' . $erro->getLine(),
        ]);

        $detalhes = ['id_pedido' => $id];
        if ($this->config->get('app.debug') === true) {
            $detalhes['depuracao'] = $erro->getMessage() . ' em ' . $erro->getFile() . ':' . $erro->getLine();
        }

        return $pedido->api()
            ? Response::erro('ERRO_INTERNO', t('erro.500'), 500, $detalhes)
            : $this->paginaErro(500, t('erro.500'), $detalhes);
    }

    /** @param array<string, string> $detalhes */
    private function paginaErro(int $estado, string $mensagem, array $detalhes = []): Response
    {
        // Sem layout: a página de erro não pode depender do que acabou de falhar.
        return Response::html($this->view->pagina('erros/erro', [
            'estado' => $estado,
            'mensagem' => $mensagem,
            'detalhes' => $detalhes,
        ], null), $estado);
    }

    /** @return array<string, string> SDD 11 §11.3 */
    private function cabecalhosSeguranca(): array
    {
        $cabecalhos = [
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; "
                . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        if (str_starts_with((string) $this->config->get('app.url'), 'https://')) {
            $cabecalhos['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $cabecalhos;
    }
}
