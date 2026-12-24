<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Services;

/** Horas de um dia para um serviço num posto, com a capacidade online de cada uma (RN-08, RN-21). Só cálculo, sem base de dados. */
final class GrelhaVagas
{
    /**
     * As horas têm passo igual à duração, a contar do início de cada intervalo. A parte do dia que não é para marcar
     * online (quota sem marcação e tecto diário) é distribuída por todo o dia, em vez de fechar as últimas horas.
     *
     * @param list<array{string, string}> $intervalos [início, fim] em HH:MM
     * @param int $quota percentagem reservada a quem chega sem marcação
     * @param int|null $maximo tecto diário de atendimentos
     * @param callable(string, string): int $balcoes quantos balcões atendem entre as duas horas
     * @return array<string, array{fim: string, balcoes: int, capacidade: int}> por hora de início
     */
    public static function calcular(array $intervalos, int $duracao, int $quota, ?int $maximo, callable $balcoes): array
    {
        $horas = [];
        $total = 0;
        foreach ($intervalos as [$inicio, $fim]) {
            for ($m = self::minutos($inicio); $m + $duracao <= self::minutos($fim); $m += $duracao) {
                $de = self::hora($m);
                $ate = self::hora($m + $duracao);
                $n = max(0, $balcoes($de, $ate));
                $total += $n;
                $horas[$de] = ['fim' => $ate, 'balcoes' => $n, 'capacidade' => 0];
            }
        }
        if ($total === 0) {
            return $horas;
        }

        $online = (int) ceil(min($total, $maximo ?? $total) * (100 - $quota) / 100);
        $acumulado = 0;
        $dadas = 0;
        foreach ($horas as &$hora) {
            $acumulado += $hora['balcoes'];
            $ateAqui = intdiv($acumulado * $online + $total - 1, $total);
            $hora['capacidade'] = $ateAqui - $dadas;
            $dadas = $ateAqui;
        }

        return $horas;
    }

    private static function minutos(string $hora): int
    {
        return 60 * (int) substr($hora, 0, 2) + (int) substr($hora, 3, 2);
    }

    private static function hora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }
}
