<?php

declare(strict_types=1);

namespace App\Modules\Fila\Controllers\Api;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Fila\Services\PainelService;
use App\Shared\Ambito;

final class PainelController
{
    public function __construct(private readonly Auth $auth, private readonly Config $config, private readonly PainelService $painel)
    {
    }

    public function estado(Request $pedido, string $codigo): Response
    {
        return Response::seMudou($pedido, $this->painel->estado($this->painel->posto($codigo, $pedido->query['token'] ?? null)));
    }

    public function acompanhar(Request $pedido, string $token): Response
    {
        return Response::seMudou($pedido, $this->painel->acompanhar($token));
    }

    public function gerar(Request $pedido, string $id): Response
    {
        return Response::sucesso(['url' => $this->config->get('app.url') . '/' . $this->painel->gerar((int) $id, Ambito::de($this->auth->funcionario()), self::ecra($pedido))], 201);
    }

    public function revogar(Request $pedido, string $id): Response
    {
        $this->painel->revogar((int) $id, Ambito::de($this->auth->funcionario()), self::ecra($pedido));

        return Response::sucesso(null);
    }

    /** @return 'painel'|'aparelho' o fim do endereço diz de que ecrã se trata */
    private static function ecra(Request $pedido): string
    {
        return str_ends_with($pedido->caminho, '/aparelho') ? 'aparelho' : 'painel';
    }
}
