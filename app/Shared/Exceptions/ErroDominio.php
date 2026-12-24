<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use RuntimeException;

/** Erro esperado, com código e estado HTTP da API (SDD 06 §6.1). A mensagem é mostrada ao utilizador. */
class ErroDominio extends RuntimeException
{
    /**
     * @param array<string, mixed>|null $detalhes
     * @param array<string, string> $cabecalhos
     */
    public function __construct(
        public readonly string $codigo,
        string $mensagem,
        public readonly int $http = 409,
        public readonly ?array $detalhes = null,
        public readonly array $cabecalhos = [],
    ) {
        parent::__construct($mensagem);
    }
}
