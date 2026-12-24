<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Services\FuncionarioService;
use App\Modules\Admin\Services\PerfilService;

/** Funcionários e perfis (SDD 06 §6.6). */
final class FuncionarioController
{
    public function __construct(private readonly Auth $auth, private readonly FuncionarioService $funcionarios, private readonly PerfilService $perfis)
    {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->funcionarios->listar($pedido->query, $this->actor());

        return Response::sucesso($pagina->linhas, 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->funcionarios->obter((int) $id, $this->actor()));
    }

    public function criar(Request $pedido): Response
    {
        $id = $this->funcionarios->criar($pedido->corpo, $this->actor());

        return Response::sucesso(['id' => $id, 'seguinte' => url("admin/funcionarios/{$id}") . '?criado=1'], 201);
    }

    public function actualizar(Request $pedido, string $id): Response
    {
        $this->funcionarios->actualizar((int) $id, $pedido->corpo, $this->actor());

        return Response::sucesso(null);
    }

    public function activar(Request $pedido, string $id): Response
    {
        $this->funcionarios->definirActivo((int) $id, true, $this->actor());

        return Response::sucesso(null);
    }

    public function desactivar(Request $pedido, string $id): Response
    {
        $this->funcionarios->definirActivo((int) $id, false, $this->actor());

        return Response::sucesso(null);
    }

    public function reporAcesso(Request $pedido, string $id): Response
    {
        $this->funcionarios->reporAcesso((int) $id, $this->actor());

        return Response::sucesso(null);
    }

    public function perfis(Request $pedido): Response
    {
        return Response::sucesso($this->perfis->listar());
    }

    public function criarPerfil(Request $pedido): Response
    {
        $id = $this->perfis->criar($pedido->corpo, $this->actor());

        return Response::sucesso(['id' => $id, 'seguinte' => url('admin/perfis') . "?perfil={$id}"], 201);
    }

    public function mudarNomePerfil(Request $pedido, string $id): Response
    {
        $this->perfis->mudarNome((int) $id, $pedido->corpo);

        return Response::sucesso(null);
    }

    public function apagarPerfil(Request $pedido, string $id): Response
    {
        $this->perfis->apagar((int) $id);

        return Response::sucesso(null);
    }

    public function definirPermissoes(Request $pedido): Response
    {
        $this->perfis->definirPermissoes($pedido->corpo, $this->actor());

        return Response::sucesso(null);
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return $this->auth->funcionario() ?? [];
    }
}
