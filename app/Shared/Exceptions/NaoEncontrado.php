<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

final class NaoEncontrado extends ErroDominio
{
    public function __construct()
    {
        parent::__construct('NAO_ENCONTRADO', t('erro.404'), 404);
    }
}
