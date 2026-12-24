<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers\Web;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Auth\Services\AnonimizacaoService;
use App\Modules\Auth\Services\DependenteService;
use App\Shared\Destino;

final class ContaPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly Config $config,
        private readonly UtenteRepository $utentes,
        private readonly SessaoRepository $sessoes,
        private readonly AnonimizacaoService $anonimizacao,
        private readonly DependenteService $dependentes,
    ) {
    }

    public function entrar(Request $pedido): Response
    {
        $seguinte = Destino::seguro($pedido->query['next'] ?? null, (string) $this->config->get('app.base'), url('conta'));
        if ($this->auth->utente() !== null) {
            return Response::redireccionar($seguinte);
        }

        return $this->entrada('conta/entrar', 'auth.entrar_titulo', ['seguinte' => $seguinte]);
    }

    public function registo(Request $pedido): Response
    {
        return $this->auth->utente() !== null
            ? Response::redireccionar(url('conta'))
            : $this->entrada('conta/registo', 'registo.titulo', ['tipos' => $this->tipos()]);
    }

    public function verificarEmail(Request $pedido, string $token): Response
    {
        return $this->entrada('conta/verificar-email', 'verificar.titulo', ['token' => $token]);
    }

    public function recuperarSenha(Request $pedido): Response
    {
        return $this->entrada('conta/recuperar-senha', 'recuperar.titulo');
    }

    public function redefinirSenha(Request $pedido, string $token): Response
    {
        return $this->entrada('conta/redefinir-senha', 'redefinir.titulo', ['token' => $token]);
    }

    public function perfil(Request $pedido): Response
    {
        return $this->pagina('perfil', ['utente' => $this->auth->utente(), 'tipos' => $this->tipos()]);
    }

    public function seguranca(Request $pedido): Response
    {
        $utente = $this->auth->utente() ?? [];

        return $this->pagina('seguranca', [
            'sessoes' => $this->sessoes->activasDoUtente((int) $utente['id']),
            'actual' => $this->auth->sessaoId(),
            'consentiu' => $utente['consentiu_saude_em'] ?? null,
        ]);
    }

    /** RF-82. Só servem para marcar em clínicas. */
    public function dependentes(Request $pedido): Response
    {
        return $this->pagina('dependentes', ['dependentes' => $this->dependentes->lista((int) ($this->auth->utente()['id'] ?? 0)), 'tipos' => $this->tipos()]);
    }

    /** Direito de acesso aos próprios dados (SDD 11 §11.4). */
    public function dados(Request $pedido): Response
    {
        return new Response((string) json_encode($this->anonimizacao->exportar((int) ($this->auth->utente()['id'] ?? 0)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="siga-os-meus-dados.json"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sair(Request $pedido): Response
    {
        $this->auth->utente();
        $this->auth->sair();

        return Response::redireccionar(url(), 303);
    }

    /** @param array<string, mixed> $dados */
    private function entrada(string $view, string $titulo, array $dados = []): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => t($titulo)] + $dados, 'entrada'));
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $nome, array $dados): Response
    {
        return Response::html($this->view->pagina("conta/{$nome}", ['titulo' => t("{$nome}.titulo"), 'activo' => $nome] + $dados, 'conta'));
    }

    /** @return array<int, string> */
    private function tipos(): array
    {
        return array_column($this->utentes->tiposDocumento(), 'nome', 'id');
    }
}
