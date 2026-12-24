<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

final class CsrfInvalido extends ErroDominio
{
    public function __construct()
    {
        parent::__construct('CSRF_INVALIDO', t('erro.419'), 419);
    }
}
