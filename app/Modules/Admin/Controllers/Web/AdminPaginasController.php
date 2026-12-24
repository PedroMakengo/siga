<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Web;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Auth\Services\LoginPendente;
use App\Shared\Destino;
use App\Shared\Totp;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;

final class AdminPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly Config $config,
        private readonly LoginPendente $pendente,
        private readonly FuncionarioRepository $funcionarios,
    ) {
    }

    public function entrar(Request $pedido): Response
    {
        $seguinte = Destino::seguro($pedido->query['next'] ?? null, (string) $this->config->get('app.base'), url('admin'));

        return $this->auth->funcionario() !== null
            ? Response::redireccionar($seguinte)
            : $this->pagina('admin/entrar', 'admin.entrar_titulo', ['seguinte' => $seguinte], 'admin-entrada');
    }

    public function codigo(Request $pedido): Response
    {
        $id = $this->pendente->funcionario();
        $conta = $id === null ? null : $this->funcionarios->activo($id);
        if ($conta === null) {
            return Response::redireccionar(url('admin/entrar'));
        }

        // Só mostra o segredo a quem ainda não tem uma aplicação associada.
        $segredo = (int) $conta['tem_dois_fatores'] === 1 ? null : $this->pendente->segredo();
        $qr = $segredo === null ? null : (new Builder(
            writer: new SvgWriter(),
            data: Totp::uri($segredo, $conta['email'], (string) $this->config->get('app.nome')),
            size: 200,
        ))->build()->getDataUri();

        return $this->pagina('admin/codigo', 'admin.codigo_titulo', ['segredo' => $segredo, 'qr' => $qr], 'admin-entrada');
    }

    public function senha(Request $pedido): Response
    {
        return $this->pagina('admin/senha', 'admin.senha_titulo', [
            'inicial' => (int) ($this->auth->funcionario()['deve_mudar_senha'] ?? 0) === 1,
        ], 'admin-entrada');
    }

    public function sair(Request $pedido): Response
    {
        $this->auth->funcionario();
        $this->auth->sair();

        return Response::redireccionar(url('admin/entrar'), 303);
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, array $dados = [], string $layout = 'admin'): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => t($titulo)] + $dados, $layout));
    }
}
