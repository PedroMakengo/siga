<?php

declare(strict_types=1);

namespace App\Shared;

/** Senhas que cumprem as regras mas são das primeiras a ser tentadas (SDD 11 §11.1). */
final class SenhasComuns
{
    public static function contem(string $senha): bool
    {
        $lista = file(dirname(__DIR__, 2) . '/config/senhas-comuns.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return in_array(mb_strtolower($senha), $lista, true);
    }
}
