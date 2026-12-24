<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Shared\Exceptions\ErroDominio;

/** Exige sessão no backoffice e, no primeiro login, a mudança da senha inicial. */
final class ExigirFuncionario
{
    public function __construct(private readonly Auth $auth)
    {
    }

    /**
     * @param callable(Request): Response $seguinte
     * @param string $modo 'senha-inicial' nas rotas que servem para a mudar
     */
    public function tratar(Request $pedido, callable $seguinte, string $modo = ''): Response
    {
        $funcionario = $this->auth->funcionario();
        // Quem só trabalha em clínicas lê consultório e paciente; quem vê de tudo lê as palavras comuns.
        usar_palavras(count($funcionario['tipos'] ?? []) === 1 && $funcionario['ambito'] !== 'GLOBAL' ? $funcionario['tipos'][0] : null);
        if ($funcionario === null) {
            if ($pedido->api()) {
                throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
            }

            return Response::redireccionar(url('admin/entrar') . '?next=' . rawurlencode(url($pedido->caminho)));
        }
        if ((int) $funcionario['deve_mudar_senha'] === 1 && $modo !== 'senha-inicial') {
            if ($pedido->api()) {
                throw new ErroDominio('MUDAR_SENHA', t('admin.mudar_senha_primeiro'), 403);
            }

            return Response::redireccionar(url('admin/senha'));
        }

        return $seguinte($pedido);
    }
}
