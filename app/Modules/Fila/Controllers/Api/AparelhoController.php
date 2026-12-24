<?php

declare(strict_types=1);

namespace App\Modules\Fila\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Modules\Fila\Services\AparelhoService;

/** Aparelho de senhas. Quem tem o token do endereço pode tirar senhas nesse posto, e mais nada. */
final class AparelhoController
{
    public function __construct(private readonly AparelhoService $aparelho)
    {
    }

    public function estado(Request $pedido, string $codigo): Response
    {
        return Response::seMudou($pedido, $this->aparelho->estado($this->aparelho->posto($codigo, $pedido->query['token'] ?? null)));
    }

    public function consultar(Request $pedido, string $codigo): Response
    {
        return Response::sucesso($this->aparelho->consultar($this->aparelho->posto($codigo, $pedido->corpo['token'] ?? null), $pedido->corpo['codigo'] ?? null));
    }

    public function senha(Request $pedido, string $codigo): Response
    {
        return Response::sucesso($this->aparelho->senha($this->aparelho->posto($codigo, $pedido->corpo['token'] ?? null), $pedido->corpo), 201);
    }
}
