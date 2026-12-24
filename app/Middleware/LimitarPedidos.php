<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Limitador;
use App\Core\Request;
use App\Core\Response;

/** Limite geral por sessão (SDD 06 §6.8). Os limites próprios de cada acção estão nos serviços. */
final class LimitarPedidos
{
    public function __construct(private readonly Limitador $limitador)
    {
    }

    /** @param callable(Request): Response $seguinte */
    public function tratar(Request $pedido, callable $seguinte): Response
    {
        $this->limitador->contar('geral', session_id() ?: $pedido->ip);

        return $seguinte($pedido);
    }
}
