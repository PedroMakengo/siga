<?php

declare(strict_types=1);

namespace App\Shared;

/** Códigos de 6 dígitos das aplicações de autenticação (RFC 6238: SHA-1, 30 segundos). */
final class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PASSO_SEG = 30;

    public static function novoSegredo(): string
    {
        $segredo = '';
        for ($i = 0; $i < 32; $i++) {
            $segredo .= self::ALFABETO[random_int(0, 31)];
        }

        return $segredo;
    }

    /** Endereço que a aplicação de autenticação lê no QR code. */
    public static function uri(string $segredo, string $conta, string $emissor): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s',
            rawurlencode($emissor),
            rawurlencode($conta),
            $segredo,
            rawurlencode($emissor),
        );
    }

    /** Aceita um passo para trás e um para a frente (relógios desacertados). Devolve o passo certo, ou null. */
    public static function verificar(string $segredo, string $codigo, ?int $agora = null): ?int
    {
        $passo = intdiv($agora ?? time(), self::PASSO_SEG);
        foreach ([$passo, $passo - 1, $passo + 1] as $tentativa) {
            if (hash_equals(self::codigo($segredo, $tentativa), $codigo)) {
                return $tentativa;
            }
        }

        return null;
    }

    public static function codigo(string $segredo, int $passo): string
    {
        $hash = hash_hmac('sha1', pack('J', $passo), self::base32($segredo), true);
        $inicio = ord($hash[19]) & 0x0F;
        $numero = unpack('N', substr($hash, $inicio, 4))[1] & 0x7FFFFFFF;

        return sprintf('%06d', $numero % 1_000_000);
    }

    private static function base32(string $texto): string
    {
        $bits = '';
        foreach (str_split($texto) as $letra) {
            $bits .= sprintf('%05b', (int) strpos(self::ALFABETO, $letra));
        }

        return implode('', array_map(
            static fn (string $byte): string => chr((int) bindec($byte)),
            array_filter(str_split($bits, 8), static fn (string $byte): bool => strlen($byte) === 8),
        ));
    }
}
