<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Catalogo\Repositories\CatalogoRepository;
use App\Shared\Exceptions\NaoEncontrado;

final class CatalogoPaginasController
{
    public function __construct(private readonly View $view, private readonly CatalogoRepository $catalogo)
    {
    }

    public function servicos(Request $pedido): Response
    {
        $porCategoria = [];
        foreach ($this->catalogo->servicos(['q' => $pedido->query['q'] ?? null, 'tipo' => $this->tipo($pedido)]) as $servico) {
            $porCategoria[$servico['categoria']][] = $servico;
        }

        return $this->pagina('catalogo/servicos', t('nav.servicos'), [
            'categorias' => $porCategoria,
            'tipos' => $this->catalogo->tipos(),
            'tipo' => $this->tipo($pedido),
            'q' => texto_ou_nulo($pedido->query['q'] ?? null) ?? '',
        ]);
    }

    public function servico(Request $pedido, string $slug): Response
    {
        $servico = $this->catalogo->servico('codigo', $slug) ?? throw new NaoEncontrado();
        usar_palavras($servico['tipo']);

        return $this->pagina('catalogo/servico', $servico['nome'], [
            'servico' => $servico,
            'postos' => $this->catalogo->postos(['servico_id' => (string) $servico['id']]),
        ]);
    }

    public function postos(Request $pedido): Response
    {
        return $this->pagina('catalogo/postos', t('nav.postos'), [
            'postos' => $this->catalogo->postos(['q' => $pedido->query['q'] ?? null, 'provincia' => $pedido->query['provincia'] ?? null, 'tipo' => $this->tipo($pedido)]),
            'tipos' => $this->catalogo->tipos(),
            'tipo' => $this->tipo($pedido),
            'provincias' => $this->catalogo->provincias(),
            'q' => texto_ou_nulo($pedido->query['q'] ?? null) ?? '',
            'provincia' => texto_ou_nulo($pedido->query['provincia'] ?? null) ?? '',
        ]);
    }

    public function posto(Request $pedido, string $codigo): Response
    {
        $posto = $this->catalogo->posto('codigo', $codigo) ?? throw new NaoEncontrado();
        usar_palavras($posto['tipo']);

        return $this->pagina('catalogo/posto', $posto['nome'], ['posto' => $posto]);
    }

    private function tipo(Request $pedido): ?string
    {
        $tipo = texto_ou_nulo($pedido->query['tipo'] ?? null);

        return in_array($tipo, tipos(), true) ? $tipo : null;
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => $titulo] + $dados));
    }
}
