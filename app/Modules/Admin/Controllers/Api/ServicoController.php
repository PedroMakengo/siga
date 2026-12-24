<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Repositories\ServicoRepository;
use App\Modules\Admin\Services\ServicoService;
use App\Modules\Disponibilidade\Services\GeradorVagas;

final class ServicoController
{
    public function __construct(
        private readonly ServicoService $servicos,
        private readonly ServicoRepository $repositorio,
        private readonly GeradorVagas $gerador,
    ) {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->repositorio->listar($pedido->query);

        return Response::sucesso($pagina->linhas, 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->servicos->obter((int) $id));
    }

    public function criar(Request $pedido): Response
    {
        return Response::sucesso(['id' => $this->servicos->criar($pedido->corpo), 'seguinte' => url('admin/servicos')], 201);
    }

    public function actualizar(Request $pedido, string $id): Response
    {
        $this->servicos->actualizar((int) $id, $pedido->corpo);

        return Response::sucesso($this->gerador->aviso());
    }

    public function activar(Request $pedido, string $id): Response
    {
        $this->servicos->definirActivo((int) $id, true);

        return Response::sucesso($this->gerador->aviso());
    }

    public function desactivar(Request $pedido, string $id): Response
    {
        $this->servicos->definirActivo((int) $id, false);

        return Response::sucesso($this->gerador->aviso());
    }
}
