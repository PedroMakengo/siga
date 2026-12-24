<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Modules\Catalogo\Repositories\CatalogoRepository;
use App\Shared\Exceptions\NaoEncontrado;

final class CatalogoController
{
    public function __construct(private readonly CatalogoRepository $catalogo)
    {
    }

    public function provincias(Request $pedido): Response
    {
        return Response::sucesso($this->catalogo->provincias());
    }

    public function postos(Request $pedido): Response
    {
        return Response::sucesso($this->catalogo->postos($pedido->query));
    }

    public function posto(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->catalogo->posto('id', $id) ?? throw new NaoEncontrado());
    }

    public function servicos(Request $pedido): Response
    {
        return Response::sucesso($this->catalogo->servicos($pedido->query));
    }

    public function servico(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->catalogo->servico('id', $id) ?? throw new NaoEncontrado());
    }
}
