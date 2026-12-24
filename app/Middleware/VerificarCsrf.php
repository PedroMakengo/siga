<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Shared\Exceptions\CsrfInvalido;

/** Exige o token em todos os pedidos que alteram dados. Vem depois de IniciarSessao. */
final class VerificarCsrf
{
    public function __construct(private readonly Csrf $csrf)
    {
    }

    /** @param callable(Request): Response $seguinte */
    public function tratar(Request $pedido, callable $seguinte): Response
    {
        if ($pedido->alteraDados()
            && !$this->csrf->valido($pedido->cabecalho('X-CSRF-Token') ?? $pedido->corpo['_csrf'] ?? null)) {
            throw new CsrfInvalido();
        }

        return $seguinte($pedido);
    }
}
