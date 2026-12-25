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

    /** Aceita também a senha sem os espaços das pontas: vêm muitas vezes atrás ao copiar uma senha provisória do email. */
    public static function confere(string $senha, string $hash): bool
    {
        if (password_verify($senha, $hash)) {
            return true;
        }
        $limpa = preg_replace('/^[\s\p{Cf}]+|[\s\p{Cf}]+$/u', '', $senha) ?? $senha;

        return $limpa !== $senha && $limpa !== '' && password_verify($limpa, $hash);
    }

    /** Gasta o mesmo tempo que uma verificação, para não se notar que a conta não existe. */
    public static function simular(string $senha): void
    {
        self::hash($senha);
    }
}
