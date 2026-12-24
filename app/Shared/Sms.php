<?php

declare(strict_types=1);

namespace App\Shared;

/** Quantos SMS ocupa um texto. É isso que o fornecedor cobra. */
final class Sms
{
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    /** Existem no alfabeto GSM, mas ocupam dois lugares. */
    private const GSM_DUPLOS = '^{}\\[~]|€';

    /**
     * Uma só letra fora do alfabeto GSM muda a mensagem inteira para Unicode, e passam a caber 70 caracteres em vez de 160.
     *
     * @return array{caracteres: int, partes: int, letras: list<string>} letras fora do alfabeto GSM
     */
    public static function contar(string $texto): array
    {
        $letras = mb_str_split($texto);
        $fora = array_values(array_unique(array_filter($letras, static fn (string $l): bool => !str_contains(self::GSM . self::GSM_DUPLOS, $l))));
        if ($fora === []) {
            $tamanho = count($letras) + count(array_filter($letras, static fn (string $l): bool => str_contains(self::GSM_DUPLOS, $l)));
            [$um, $varios] = [160, 153];
        } else {
            $tamanho = intdiv(strlen(mb_convert_encoding($texto, 'UTF-16BE', 'UTF-8')), 2);
            [$um, $varios] = [70, 67];
        }

        return ['caracteres' => $tamanho, 'partes' => $tamanho <= $um ? 1 : (int) ceil($tamanho / $varios), 'letras' => $fora];
    }
}
