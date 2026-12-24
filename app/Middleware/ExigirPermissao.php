<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;

/**
 * RBAC (SDD 08 §8.1). Vem depois de ExigirFuncionario: `[ExigirPermissao::class, 'fila.atender']`.
 * Com 'global' a seguir, recusa também os perfis limitados a postos.
 */
final class ExigirPermissao
{
    public function __construct(private readonly Auth $auth)
    {
    }

    /** @param callable(Request): Response $seguinte */
    public function tratar(Request $pedido, callable $seguinte, string $permissao, string $ambito = ''): Response
    {
        $funcionario = $this->auth->funcionario();
        if (!in_array($permissao, $funcionario['permissoes'] ?? [], true)
            || ($ambito === 'global' && !Ambito::de($funcionario)->global())) {
            throw new ErroDominio('SEM_PERMISSAO', t('erro.403'), 403);
        }

        return $seguinte($pedido);
    }
}
