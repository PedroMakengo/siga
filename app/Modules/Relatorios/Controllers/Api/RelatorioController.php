<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Controllers\Api;

use App\Core\Auth;
use App\Core\Limitador;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Relatorios\Services\ExportacaoService;

final class RelatorioController
{
    private const TIPOS_MIME = ['pdf' => 'application/pdf', 'csv' => 'text/csv; charset=utf-8', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    public function __construct(private readonly Auth $auth, private readonly Limitador $limitador, private readonly ExportacaoService $exportacoes)
    {
    }

    public function exportar(Request $pedido, string $tipo, string $formato): Response
    {
        $funcionario = $this->auth->funcionario() ?? [];
        $this->limitador->contar('relatorios', "funcionario-{$funcionario['id']}");
        $feito = $this->exportacoes->pedir($tipo, $formato, $pedido->query, $funcionario);

        return $feito === null
            ? Response::redireccionar(url('admin/relatorios') . '?pedido=1#pedidos', 303)
            : self::anexo($feito['nome'], $feito['conteudo']);
    }

    public function descarregar(Request $pedido, string $id): Response
    {
        $ficheiro = $this->exportacoes->ficheiro((int) $id, (int) ($this->auth->funcionario()['id'] ?? 0));

        return self::anexo($ficheiro['nome'], (string) file_get_contents($ficheiro['caminho']));
    }

    private static function anexo(string $nome, string $conteudo): Response
    {
        return new Response($conteudo, 200, [
            'Content-Type' => self::TIPOS_MIME[pathinfo($nome, PATHINFO_EXTENSION)],
            'Content-Disposition' => "attachment; filename=\"{$nome}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
