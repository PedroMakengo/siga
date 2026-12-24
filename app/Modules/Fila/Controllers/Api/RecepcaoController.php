<?php

declare(strict_types=1);

namespace App\Modules\Fila\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Fila\Services\AparelhoService;
use App\Modules\Fila\Services\SenhaService;
use App\Shared\Ambito;

final class RecepcaoController
{
    public function __construct(private readonly Auth $auth, private readonly SenhaService $senhas, private readonly AparelhoService $aparelho)
    {
    }

    /** O código vai no corpo, e não no endereço, para não ficar nos registos do servidor. */
    public function consultar(Request $pedido): Response
    {
        return Response::sucesso($this->senhas->consultar($pedido->corpo, $this->ambito()));
    }

    public function checkin(Request $pedido): Response
    {
        return Response::sucesso($this->senhas->checkin($pedido->corpo, $this->ambito()), 201);
    }

    public function presencial(Request $pedido): Response
    {
        return Response::sucesso($this->senhas->presencial($pedido->corpo, $this->ambito()), 201);
    }

    public function estado(Request $pedido): Response
    {
        $posto = (int) ($pedido->query['posto_id'] ?? 0);

        return Response::seMudou($pedido, $this->senhas->recepcao($posto, $this->ambito()) + ['aparelho' => $this->aparelho->sinal($posto)]);
    }

    public function prioridade(Request $pedido, string $id): Response
    {
        $this->senhas->prioridade((int) $id, marcado($pedido->corpo['prioritario'] ?? null), $this->ambito());

        return Response::sucesso(null);
    }

    public function talao(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->senhas->segundaVia((int) $id, $this->ambito()));
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
