<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

final class MetodoNaoPermitido extends ErroDominio
{
    /** @param list<string> $permitidos */
    public function __construct(array $permitidos)
    {
        parent::__construct('METODO_NAO_PERMITIDO', t('erro.405'), 405, null, ['Allow' => implode(', ', $permitidos)]);
    }
}
