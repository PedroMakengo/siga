<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class IniciarSessao
{
    public function __construct(private readonly Session $sessao)
    {
    }

    /** @param callable(Request): Response $seguinte */
    public function tratar(Request $pedido, callable $seguinte): Response
    {
        $this->sessao->iniciar($pedido->backoffice());

        return $seguinte($pedido);
    }
}
