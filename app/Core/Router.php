<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\MetodoNaoPermitido;
use App\Shared\Exceptions\NaoEncontrado;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;

use function FastRoute\simpleDispatcher;

/**
 * Rotas com middleware. Cada middleware é uma classe com
 * `tratar(Request, callable, ...argumentos): Response`. Com argumentos, escreve-se
 * `[Classe::class, 'argumento']` em vez de `Classe::class`.
 */
final class Router
{
    /** @var list<array{0: string, 1: string, 2: array{accao: array{0: class-string, 1: string}, middleware: list<class-string|list<string>>}}> */
    private array $rotas = [];

    /**
     * @param array{0: class-string, 1: string} $accao [Controller::class, 'metodo']
     * @param list<class-string|list<string>> $middleware
     */
    public function adicionar(string $metodo, string $caminho, array $accao, array $middleware = []): void
    {
        $this->rotas[] = [$metodo, $caminho, ['accao' => $accao, 'middleware' => $middleware]];
    }

    /**
     * @param array{0: class-string, 1: string} $accao
     * @param list<class-string|list<string>> $middleware
     */
    public function get(string $caminho, array $accao, array $middleware = []): void
    {
        $this->adicionar('GET', $caminho, $accao, $middleware);
    }

    /**
     * @param array{0: class-string, 1: string} $accao
     * @param list<class-string|list<string>> $middleware
     */
    public function post(string $caminho, array $accao, array $middleware = []): void
    {
        $this->adicionar('POST', $caminho, $accao, $middleware);
    }

    /** @return array{accao: array{0: class-string, 1: string}, middleware: list<class-string|list<string>>, parametros: array<string, string>} */
    public function resolver(string $metodo, string $caminho): array
    {
        $despachante = simpleDispatcher(function (RouteCollector $colector): void {
            foreach ($this->rotas as [$metodo, $caminho, $destino]) {
                $colector->addRoute($metodo, $caminho, $destino);
            }
        });

        $resultado = $despachante->dispatch($metodo, $caminho);

        return match ($resultado[0]) {
            Dispatcher::FOUND => $resultado[1] + ['parametros' => $resultado[2]],
            Dispatcher::METHOD_NOT_ALLOWED => throw new MetodoNaoPermitido($resultado[1]),
            default => throw new NaoEncontrado(),
        };
    }
}
