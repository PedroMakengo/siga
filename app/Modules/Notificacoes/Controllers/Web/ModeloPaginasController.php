<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Notificacoes\Services\ModeloService;

/** Páginas dos modelos de email e SMS. Toda a escrita passa pela API. */
final class ModeloPaginasController
{
    public function __construct(private readonly View $view, private readonly ModeloService $modelos)
    {
    }

    public function lista(Request $pedido): Response
    {
        return $this->pagina('admin/modelos/lista', t('admin.modelos'), ['grupos' => $this->modelos->listar()]);
    }

    public function editar(Request $pedido, string $id): Response
    {
        $modelo = $this->modelos->obter((int) $id);

        return $this->pagina('admin/modelos/editar', t("modelo.{$modelo['chave']}") . ' · ' . t("modelo.canal_{$modelo['canal']}"), [
            'm' => $modelo,
            'canais' => $this->modelos->canais($modelo['chave']),
            'exemplo' => $this->modelos->previsualizar((int) $id),
        ]);
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => $titulo, 'activo' => 'modelos'] + $dados, 'admin'));
    }
}
