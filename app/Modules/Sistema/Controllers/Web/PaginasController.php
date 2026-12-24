<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Catalogo\Repositories\CatalogoRepository;

final class PaginasController
{
    public function __construct(private readonly View $view, private readonly Database $db, private readonly ParametroService $parametros, private readonly CatalogoRepository $catalogo)
    {
    }

    public function inicio(Request $pedido): Response
    {
        $categorias = [];
        foreach ($servicos = $this->catalogo->servicos() as $servico) {
            $categorias[t("tipo.{$servico['tipo']}") . ': ' . $servico['categoria']][] = $servico;
        }
        $postos = $this->catalogo->postos();

        return Response::html($this->view->pagina('paginas/inicio', [
            'titulo' => t('inicio.titulo'),
            'categorias' => $categorias,
            'servicos' => CatalogoRepository::variados($servicos, 12),
            'tipos' => $this->catalogo->tipos(),
            'icones' => $this->catalogo->icones(),
            'postos' => $postos,
            'provincias' => array_count_values(array_column($postos, 'provincia')),
            'p' => $this->regras(),
        ]));
    }

    public function ajuda(Request $pedido): Response
    {
        return Response::html($this->view->pagina('paginas/ajuda', ['titulo' => t('ajuda.titulo'), 'p' => $this->regras()]));
    }

    /** @return array<string, int> os prazos e limites em vigor, para os textos de ajuda */
    private function regras(): array
    {
        $p = [];
        foreach (['antecedencia_min_horas', 'antecedencia_max_dias', 'cancelamento_min_horas', 'max_reagendamentos', 'tolerancia_atraso_min', 'faltas_limite', 'faltas_janela_dias', 'suspensao_dias'] as $chave) {
            $p[$chave] = $this->parametros->inteiro($chave);
        }

        return $p;
    }

    /** O service worker guarda-a para mostrar quando não há rede. */
    public function semLigacao(Request $pedido): Response
    {
        return Response::html($this->view->pagina('paginas/sem-ligacao', [], null));
    }

    /** Páginas do mapa (SDD 07 §7.1) que ainda não foram entregues. */
    public function brevemente(Request $pedido): Response
    {
        return Response::html($this->view->pagina('paginas/brevemente', ['titulo' => t('brevemente.titulo')]));
    }

    /** Só em ambiente local. */
    public function componentes(Request $pedido): Response
    {
        return Response::html($this->view->pagina('paginas/componentes', ['titulo' => 'Componentes']));
    }

    /** Só em ambiente local: os emails e SMS que ainda não foram enviados. */
    public function mensagens(Request $pedido): Response
    {
        return Response::html($this->view->pagina('paginas/mensagens', [
            'titulo' => 'Mensagens',
            'mensagens' => $this->db->linhas("SELECT * FROM notificacoes WHERE estado = 'PENDENTE' ORDER BY id DESC LIMIT 30"),
        ]));
    }
}
