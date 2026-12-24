<?php

declare(strict_types=1);

namespace App\Modules\Fila\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Fila\Services\BalcaoService;
use App\Shared\Ambito;
use App\Shared\Exceptions\NaoEncontrado;

/** Todas as acções devolvem o estado novo do balcão, para o ecrã não ter de o ir buscar. */
final class BalcaoController
{
    public function __construct(private readonly Auth $auth, private readonly BalcaoService $balcao, private readonly FilaRepository $fila)
    {
    }

    public function ver(Request $pedido): Response
    {
        return Response::seMudou($pedido, $this->balcao->estado($this->eu()));
    }

    public function abrir(Request $pedido): Response
    {
        $this->balcao->abrir($pedido->corpo, $this->eu(), $this->ambito());

        return $this->estado(201);
    }

    public function pausa(Request $pedido): Response
    {
        marcado($pedido->corpo['retomar'] ?? null) ? $this->balcao->retomar($this->eu()) : $this->balcao->pausar($pedido->corpo, $this->eu());

        return $this->estado();
    }

    public function fechar(Request $pedido): Response
    {
        $this->balcao->encerrar($this->eu());

        return $this->estado();
    }

    public function chamar(Request $pedido): Response
    {
        $this->balcao->chamarProxima($this->eu());

        return $this->estado();
    }

    public function rechamar(Request $pedido, string $id): Response
    {
        $this->balcao->rechamar((int) $id, $this->eu());

        return $this->estado();
    }

    public function iniciar(Request $pedido, string $id): Response
    {
        $this->balcao->iniciar((int) $id, $this->eu());

        return $this->estado();
    }

    public function terminar(Request $pedido, string $id): Response
    {
        $this->balcao->terminar((int) $id, $pedido->corpo, $this->eu());

        return $this->estado();
    }

    public function ausente(Request $pedido, string $id): Response
    {
        $this->balcao->ausente((int) $id, $this->eu());

        return $this->estado();
    }

    public function transferir(Request $pedido, string $id): Response
    {
        $nova = $this->balcao->transferir((int) $id, $pedido->corpo, $this->eu());

        return Response::sucesso($this->balcao->estado($this->eu()) + ['senha_nova' => $nova]);
    }

    /** A fila de um posto inteiro, ou só de um serviço. */
    public function fila(Request $pedido): Response
    {
        $id = (int) ($pedido->query['posto_id'] ?? 0);
        $posto = ($this->ambito()->permite($id) ? $this->fila->posto($id) : null) ?? throw new NaoEncontrado();
        $servico = (int) ($pedido->query['servico_id'] ?? 0);

        return Response::seMudou($pedido, array_map(BalcaoService::linha(...), $this->fila->espera($posto, $servico === 0 ? $this->fila->servicosDoPosto($id) : [$servico])));
    }

    private function estado(int $http = 200): Response
    {
        return Response::sucesso($this->balcao->estado($this->eu()), $http);
    }

    private function eu(): int
    {
        return (int) ($this->auth->funcionario()['id'] ?? 0);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
