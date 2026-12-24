<?php

declare(strict_types=1);

namespace App\Shared;

/** Para onde ir depois do login. Só aceita páginas desta aplicação. */
final class Destino
{
    public static function seguro(mixed $pedido, string $base, string $omissao): string
    {
        return is_string($pedido)
            && preg_match('~^/(?!/)[^\\\\\x00-\x20]*$~D', $pedido) === 1
            && ($base === '' || $pedido === $base || str_starts_with($pedido, $base . '/'))
            && !str_contains($pedido, '/../')
            ? $pedido
            : $omissao;
    }
}
