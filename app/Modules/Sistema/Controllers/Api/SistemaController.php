<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Controllers\Api;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Sistema\Services\SaudeService;

final class SistemaController
{
    public function __construct(private readonly Csrf $csrf, private readonly SaudeService $saude)
    {
    }

    public function csrf(Request $pedido): Response
    {
        return Response::sucesso(['token' => $this->csrf->token()]);
    }

    public function saude(Request $pedido): Response
    {
        $verificacoes = $this->saude->verificar();
        $ok = !in_array(false, $verificacoes, true);

        return Response::json(['ok' => $ok, 'verificacoes' => $verificacoes], $ok ? 200 : 503);
    }
}
