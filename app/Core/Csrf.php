<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    private const CHAVE = '_csrf';

    public function __construct(private readonly Session $sessao)
    {
    }

    public function token(): string
    {
        $token = $this->sessao->get(self::CHAVE);
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->sessao->definir(self::CHAVE, $token);
        }

        return $token;
    }

    public function valido(mixed $recebido): bool
    {
        $esperado = $this->sessao->get(self::CHAVE);

        return is_string($esperado) && is_string($recebido) && hash_equals($esperado, $recebido);
    }
}
