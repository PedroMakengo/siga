<?php

declare(strict_types=1);

namespace App\Shared;

/** Hash de senhas (SDD 11 §11.1): Argon2id, ou bcrypt com custo 12 se o PHP não o tiver. */
final class Senha
{
    public static function hash(string $senha): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_hash($senha, PASSWORD_ARGON2ID)
            : password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function confere(string $senha, string $hash): bool
    {
        return password_verify($senha, $hash);
    }

    /** Gasta o mesmo tempo que uma verificação, para não se notar que a conta não existe. */
    public static function simular(string $senha): void
    {
        self::hash($senha);
    }
}
