<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Controllers\Api;

use App\Core\Auth;
use App\Core\Limitador;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Auditoria\Services\ConsultaAuditoria;

final class AuditoriaController
{
    public function __construct(private readonly Auth $auth, private readonly Limitador $limitador, private readonly ConsultaAuditoria $consulta)
    {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->consulta->listar(ConsultaAuditoria::filtros($pedido->query), $pedido->query['pagina'] ?? 1);
        $ler = static fn (?string $json): mixed => $json === null ? null : json_decode($json, true);

        return Response::sucesso(array_map(static fn (array $l): array => ['dados_antes' => $ler($l['dados_antes']), 'dados_depois' => $ler($l['dados_depois'])] + $l, $pagina->linhas), 200, $pagina->meta());
    }

    public function exportar(Request $pedido): Response
    {
        $this->limitador->contar('relatorios', 'funcionario-' . ($this->auth->funcionario()['id'] ?? 0));
        $f = ConsultaAuditoria::filtros($pedido->query);

        return new Response($this->consulta->exportar($f), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"siga-auditoria-{$f['de']}-a-{$f['ate']}.csv\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
