<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Shared\Exceptions\ErroDominio;

final class ExigirUtente
{
    public function __construct(private readonly Auth $auth)
    {
    }

    /** @param callable(Request): Response $seguinte */
    public function tratar(Request $pedido, callable $seguinte): Response
    {
        if ($this->auth->utente() !== null) {
            return $seguinte($pedido);
        }
        if ($pedido->api()) {
            throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
        }

        return Response::redireccionar(url('entrar') . '?next=' . rawurlencode(url($pedido->caminho) . ($pedido->query === [] ? '' : '?' . http_build_query($pedido->query))));
    }
}
