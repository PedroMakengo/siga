<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Services\CadastroService;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Disponibilidade\Services\GeradorVagas;

/** Entidades, categorias, feriados e parâmetros globais. */
final class CadastroController
{
    public function __construct(
        private readonly CadastroService $cadastros,
        private readonly ParametroService $parametros,
        private readonly GeradorVagas $gerador,
    ) {
    }

    public function entidades(Request $pedido): Response
    {
        return Response::sucesso($this->cadastros->entidades());
    }

    public function criarEntidade(Request $pedido): Response
    {
        return $this->guardar('entidades', null, $pedido);
    }

    public function actualizarEntidade(Request $pedido, string $id): Response
    {
        return $this->guardar('entidades', $id, $pedido);
    }

    public function activarEntidade(Request $pedido, string $id): Response
    {
        $this->cadastros->definirEntidadeActiva((int) $id, true);

        return Response::sucesso(null);
    }

    public function desactivarEntidade(Request $pedido, string $id): Response
    {
        $this->cadastros->definirEntidadeActiva((int) $id, false);

        return Response::sucesso(null);
    }

    public function categorias(Request $pedido): Response
    {
        return Response::sucesso($this->cadastros->categorias());
    }

    public function criarCategoria(Request $pedido): Response
    {
        return $this->guardar('categorias_servico', null, $pedido);
    }

    public function actualizarCategoria(Request $pedido, string $id): Response
    {
        return $this->guardar('categorias_servico', $id, $pedido);
    }

    public function apagarCategoria(Request $pedido, string $id): Response
    {
        $this->cadastros->apagar('categorias_servico', (int) $id);

        return Response::sucesso(null);
    }

    public function feriados(Request $pedido): Response
    {
        return Response::sucesso($this->cadastros->feriados(CadastroService::ano($pedido->query['ano'] ?? null)));
    }

    public function criarFeriado(Request $pedido): Response
    {
        return $this->guardar('feriados', null, $pedido);
    }

    public function actualizarFeriado(Request $pedido, string $id): Response
    {
        return $this->guardar('feriados', $id, $pedido);
    }

    public function apagarFeriado(Request $pedido, string $id): Response
    {
        $this->cadastros->apagar('feriados', (int) $id);

        return Response::sucesso(null);
    }

    public function parametros(Request $pedido): Response
    {
        return Response::sucesso($this->parametros->listar());
    }

    public function definirParametros(Request $pedido): Response
    {
        $antes = $this->parametros->inteiro('antecedencia_max_dias');
        $this->parametros->guardar($pedido->corpo);
        if ($this->parametros->inteiro('antecedencia_max_dias') > $antes) {
            $this->gerador->actualizarTodos(); // há mais dias para abrir
        }

        return Response::sucesso(null);
    }

    /** @param 'entidades'|'categorias_servico'|'feriados' $tabela */
    private function guardar(string $tabela, ?string $id, Request $pedido): Response
    {
        $gravado = $this->cadastros->guardar($tabela, $id === null ? null : (int) $id, $pedido->corpo);

        return Response::sucesso(['id' => $gravado] + ($this->gerador->aviso() ?? []), $id === null ? 201 : 200);
    }
}
