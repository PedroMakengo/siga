<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

final class ErroValidacao extends ErroDominio
{
    /** @param array<string, list<string>> $campos */
    public function __construct(public readonly array $campos, ?string $mensagem = null)
    {
        parent::__construct('VALIDACAO', $mensagem ?? t('erro.422'), 422);
    }
}
