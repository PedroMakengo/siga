<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Auditoria\Services\ConsultaAuditoria;
use App\Modules\Auditoria\Services\LeituraAuditoria;
use App\Shared\Exceptions\ErroValidacao;

final class AuditoriaPaginasController
{
    public function __construct(private readonly View $view, private readonly Auth $auth, private readonly ConsultaAuditoria $consulta, private readonly LeituraAuditoria $leitura)
    {
    }

    public function lista(Request $pedido): Response
    {
        $erro = null;
        try {
            $filtros = ConsultaAuditoria::filtros($pedido->query);
        } catch (ErroValidacao $e) {
            $erro = array_values($e->campos)[0][0] ?? null;
            $filtros = ConsultaAuditoria::filtros(['de' => null, 'ate' => null] + $pedido->query);
        }

        $pagina = $this->consulta->listar($filtros, $pedido->query['pagina'] ?? 1);

        return Response::html($this->view->pagina('admin/auditoria', [
            'titulo' => t('admin.auditoria'), 'activo' => 'auditoria', 'erro' => $erro, 'filtros' => $filtros, 'pagina' => $pagina,
            'registos' => $this->leitura->preparar($pagina->linhas, $this->auth->funcionario()['permissoes'] ?? []),
            'registo' => $filtros['entidade'] !== '' && $filtros['entidade_id'] !== '' ? $this->leitura->nome($filtros['entidade'], (int) $filtros['entidade_id']) : null,
        ], 'admin'));
    }
}
