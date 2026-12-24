<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Services\ProfissionalService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;

/** Médicos (SDD 16 §16.3). */
final class ProfissionalController
{
    public function __construct(private readonly Auth $auth, private readonly ProfissionalService $medicos, private readonly GeradorVagas $gerador)
    {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->medicos->listar($pedido->query, $this->ambito());

        return Response::sucesso($pagina->linhas, 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->medicos->obter((int) $id, $this->ambito()));
    }

    public function criar(Request $pedido): Response
    {
        $id = $this->medicos->criar($pedido->corpo, $this->ambito());

        return Response::sucesso(['id' => $id, 'seguinte' => url("admin/medicos/{$id}/horario") . '?criado=1'], 201);
    }

    public function actualizar(Request $pedido, string $id): Response
    {
        $this->medicos->actualizar((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function activar(Request $pedido, string $id): Response
    {
        $this->medicos->definirActivo((int) $id, true, $this->ambito());

        return Response::sucesso(null);
    }

    public function desactivar(Request $pedido, string $id): Response
    {
        $this->medicos->definirActivo((int) $id, false, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    public function definirHorario(Request $pedido, string $id, string $posto): Response
    {
        $this->medicos->definirHorario((int) $id, (int) $posto, $pedido->corpo, $this->ambito());

        return Response::sucesso($this->gerador->aviso());
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
