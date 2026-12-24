<?php

declare(strict_types=1);

namespace App\Shared;

use DateTimeImmutable;

/** Feriados nacionais de Angola, incluindo os que dependem da Páscoa. Não inclui as pontes nem as tolerâncias de ponto. */
final class FeriadosAngola
{
    /** @return array<string, string> data (AAAA-MM-DD) => nome, por ordem */
    public static function doAno(int $ano): array
    {
        $pascoa = self::pascoa($ano);
        $feriados = [
            "{$ano}-01-01" => 'Ano Novo',
            "{$ano}-02-04" => 'Dia do Início da Luta Armada de Libertação Nacional',
            $pascoa->modify('-47 days')->format('Y-m-d') => 'Carnaval',
            "{$ano}-03-08" => 'Dia Internacional da Mulher',
            "{$ano}-03-23" => 'Dia da Libertação da África Austral',
            $pascoa->modify('-2 days')->format('Y-m-d') => 'Sexta-feira Santa',
            "{$ano}-04-04" => 'Dia da Paz e da Reconciliação Nacional',
            "{$ano}-05-01" => 'Dia Internacional do Trabalhador',
            "{$ano}-09-17" => 'Dia do Fundador da Nação e do Herói Nacional',
            "{$ano}-11-02" => 'Dia dos Finados',
            "{$ano}-11-11" => 'Dia da Independência Nacional',
            "{$ano}-12-25" => 'Dia de Natal',
        ];
        ksort($feriados);

        return $feriados;
    }

    /** Domingo de Páscoa no calendário gregoriano (algoritmo de Meeus/Jones/Butcher). */
    public static function pascoa(int $ano): DateTimeImmutable
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $e = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $d - $c % 4) % 7;
        $f = $d + $e - 7 * intdiv($a + 11 * $d + 22 * $e, 451) + 114;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, intdiv($f, 31), $f % 31 + 1));
    }
}
