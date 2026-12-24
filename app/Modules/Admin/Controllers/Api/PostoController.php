<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;

/** O PostoService decide o que cada âmbito pode fazer. */
final class PostoController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly PostoService $postos,
        private readonly PostoRepository $repositorio,
        private readonly ParametroService $parametros,
        private readonly GeradorVagas $gerador,
    ) {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->repositorio->listar($this->ambito(), $pedido->query);

        return Response::sucesso($pagina->linhas, 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->postos->obter((int) $id, $this->ambito()));
    }

    public function criar(Request $pedido): Response
    {
        $id = $this->postos->criar($pedido->corpo, $this->ambito());

        return Response::sucesso(['id' => $id, 'seguinte' => url("admin/postos/{$id}/horario")], 201);
    }

    public function actualizar(Request $pedido, string $id): Response
    {
        $this->postos->actualizar((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function activar(Request $pedido, string $id): Response
    {
        $this->postos->definirActivo((int) $id, true, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function desactivar(Request $pedido, string $id): Response
    {
        $this->postos->definirActivo((int) $id, false, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function horario(Request $pedido, string $id): Response
    {
        $this->postos->obter((int) $id, $this->ambito());

        return Response::sucesso($this->repositorio->horario((int) $id));
    }

    public function definirHorario(Request $pedido, string $id): Response
    {
        $this->postos->definirHorario((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function servicos(Request $pedido, string $id): Response
    {
        $this->postos->obter((int) $id, $this->ambito());

        return Response::sucesso($this->repositorio->servicosPossiveis((int) $id));
    }

    public function definirServicos(Request $pedido, string $id): Response
    {
        $this->postos->definirServicos((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function balcoes(Request $pedido, string $id): Response
    {
        $this->postos->obter((int) $id, $this->ambito());

        return Response::sucesso($this->repositorio->balcoes((int) $id));
    }

    public function criarBalcao(Request $pedido, string $id): Response
    {
        return Response::sucesso(['id' => $this->postos->guardarBalcao((int) $id, null, $pedido->corpo, $this->ambito())] + ($this->gerador->aviso() ?? []), 201);
    }

    public function actualizarBalcao(Request $pedido, string $id, string $balcao): Response
    {
        $this->postos->guardarBalcao((int) $id, (int) $balcao, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function activarBalcao(Request $pedido, string $id, string $balcao): Response
    {
        $this->postos->definirBalcaoActivo((int) $id, (int) $balcao, true, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function desactivarBalcao(Request $pedido, string $id, string $balcao): Response
    {
        $this->postos->definirBalcaoActivo((int) $id, (int) $balcao, false, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function parametros(Request $pedido, string $id): Response
    {
        $this->postos->obter((int) $id, $this->ambito());

        return Response::sucesso($this->parametros->listar((int) $id));
    }

    public function definirParametros(Request $pedido, string $id): Response
    {
        $this->postos->obter((int) $id, $this->ambito());
        $this->parametros->guardar($pedido->corpo, (int) $id);
        $this->gerador->actualizarPosto((int) $id);

        return Response::sucesso($this->gerador->aviso());
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
