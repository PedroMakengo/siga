<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Services\SuspensaoService;
use App\Shared\Ambito;

final class SuspensaoController
{
    public function __construct(private readonly Auth $auth, private readonly SuspensaoService $suspensoes)
    {
    }

    public function listar(Request $pedido): Response
    {
        return Response::sucesso($this->suspensoes->listar(Ambito::de($this->auth->funcionario())));
    }

    public function levantar(Request $pedido, string $id): Response
    {
        $this->suspensoes->levantar((int) $id, $pedido->corpo, Ambito::de($this->auth->funcionario()));

        return Response::sucesso(null);
    }
}
