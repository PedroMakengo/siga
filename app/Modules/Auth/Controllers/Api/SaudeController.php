<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Auth\Services\ContaService;
use App\Modules\Auth\Services\DependenteService;

/** Consentimento e pessoas a cargo (SDD 16 §16.4). Só existe nas clínicas. */
final class SaudeController
{
    public function __construct(private readonly Auth $auth, private readonly ContaService $contas, private readonly DependenteService $dependentes)
    {
    }

    public function consentir(Request $pedido): Response
    {
        $this->contas->consentir($this->utente(), $pedido->corpo);

        return Response::sucesso(null);
    }

    public function retirar(Request $pedido): Response
    {
        $this->contas->retirarConsentimento($this->utente());

        return Response::sucesso(null);
    }

    public function dependentes(Request $pedido): Response
    {
        return Response::sucesso($this->dependentes->lista($this->utente()));
    }

    /** A meio de uma marcação (`marcacao`), volta a ela já com a pessoa escolhida. */
    public function criarDependente(Request $pedido): Response
    {
        $id = $this->dependentes->criar($this->utente(), $pedido->corpo);
        $marcacao = (int) (texto_ou_nulo($pedido->corpo['marcacao'] ?? null) ?? 0);

        return Response::sucesso(['id' => $id] + ($marcacao === 0 ? [] : ['seguinte' => url('marcar') . "?marcacao={$marcacao}&para={$id}"]), 201);
    }

    public function actualizarDependente(Request $pedido, string $id): Response
    {
        $this->dependentes->actualizar($this->utente(), (int) $id, $pedido->corpo);

        return Response::sucesso(null);
    }

    public function removerDependente(Request $pedido, string $id): Response
    {
        $this->dependentes->remover($this->utente(), (int) $id);

        return Response::sucesso(null);
    }

    private function utente(): int
    {
        return (int) ($this->auth->utente()['id'] ?? 0);
    }
}
