<?php

declare(strict_types=1);

namespace App\Shared;

use DateTimeInterface;

/** Semana civil ISO-8601, segunda a domingo (RN-01). Igual a YEARWEEK(data, 3) no MySQL. */
final class SemanaIso
{
    public static function chave(DateTimeInterface $data): int
    {
        // `o` é o ano da semana, que pode ser diferente do ano civil no fim de Dezembro e início de Janeiro.
        return (int) $data->format('oW');
    }
}
