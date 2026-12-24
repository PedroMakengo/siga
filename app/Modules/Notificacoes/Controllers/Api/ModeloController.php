<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Notificacoes\Services\ModeloService;

final class ModeloController
{
    public function __construct(private readonly ModeloService $modelos, private readonly Auth $auth)
    {
    }

    public function listar(Request $pedido): Response
    {
        return Response::sucesso($this->modelos->listar());
    }

    public function guardar(Request $pedido, string $id): Response
    {
        $this->modelos->guardar((int) $id, $pedido->corpo);

        // O texto pode ter sido arrumado ao guardar: a página fica com o que está na base de dados.
        return Response::sucesso(array_intersect_key($this->modelos->obter((int) $id), ['assunto' => 0, 'corpo' => 0, 'alterado' => 0]));
    }

    public function previsualizar(Request $pedido, string $id): Response
    {
        return Response::sucesso($this->modelos->previsualizar((int) $id, $pedido->corpo));
    }

    public function testar(Request $pedido, string $id): Response
    {
        $destino = $this->modelos->testar((int) $id, $pedido->corpo, (int) ($this->auth->funcionario()['id'] ?? 0));

        return Response::sucesso(['mensagem' => t('modelo.testado', ['destino' => $destino])]);
    }

    public function repor(Request $pedido, string $id): Response
    {
        $this->modelos->repor((int) $id);

        return Response::sucesso(null);
    }
}
