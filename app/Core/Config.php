<?php

declare(strict_types=1);

namespace App\Core;

/** Configuração lida de config/*.php, com acesso por pontos: `app.url`. */
final class Config
{
    /** @param array<string, mixed> $valores */
    public function __construct(private readonly array $valores)
    {
    }

    public static function carregar(string $pasta): self
    {
        $valores = [];
        foreach (['app', 'database', 'limites', 'correio', 'sms', 'parametros', 'provincias', 'tipos', 'modelos'] as $nome) {
            $valores[$nome] = require "{$pasta}/{$nome}.php";
        }

        return new self($valores);
    }

    public function get(string $chave, mixed $omissao = null): mixed
    {
        $valor = $this->valores;
        foreach (explode('.', $chave) as $parte) {
            if (!is_array($valor) || !array_key_exists($parte, $valor)) {
                return $omissao;
            }
            $valor = $valor[$parte];
        }

        return $valor;
    }

    public function local(): bool
    {
        return in_array($this->get('app.env'), ['local', 'testing'], true);
    }
}
