<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Services\UtenteService;
use App\Shared\Ambito;
use App\Shared\Formatos;

final class UtenteController
{
    public function __construct(private readonly Auth $auth, private readonly UtenteService $utentes)
    {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->utentes->pesquisar($pedido->query, $this->ambito());

        return $pagina === null ? Response::sucesso([]) : Response::sucesso(array_map(static fn (array $u): array => [
            'numero_documento' => Formatos::documentoOculto($u['numero_documento']), 'telemovel' => Formatos::telemovelOculto($u['telemovel']),
        ] + $u, $pagina->linhas), 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->utentes->ficha((int) $id, $this->ambito()));
    }

    public function bloquear(Request $pedido, string $id): Response
    {
        $this->utentes->bloquear((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso(null);
    }

    public function desbloquear(Request $pedido, string $id): Response
    {
        $this->utentes->desbloquear((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso(null);
    }

    public function reenviarVerificacao(Request $pedido, string $id): Response
    {
        $this->utentes->reenviarVerificacao((int) $id, $this->ambito());

        return Response::sucesso(null);
    }

    public function anonimizar(Request $pedido, string $id): Response
    {
        $this->utentes->anonimizar((int) $id, $pedido->corpo, $this->ambito());

        return Response::sucesso(['seguinte' => url('admin/utentes')]);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
