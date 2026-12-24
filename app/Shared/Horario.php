<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Exceptions\ErroValidacao;

/** Horário semanal de um posto: dia ISO (1 = segunda) => intervalos [início, fim] em HH:MM. */
final class Horario
{
    private const MAXIMO_POR_DIA = 4;

    /**
     * Valida o que veio do formulário. Linhas totalmente vazias são ignoradas.
     *
     * @return array<int, list<array{string, string}>>
     */
    public static function validar(mixed $dados): array
    {
        $horario = [];
        $erros = [];
        foreach (range(1, 7) as $dia) {
            $intervalos = [];
            foreach (is_array($dados) && is_array($dados[$dia] ?? null) ? $dados[$dia] : [] as $linha) {
                $inicio = is_array($linha) ? ($linha['inicio'] ?? '') : '';
                $fim = is_array($linha) ? ($linha['fim'] ?? '') : '';
                if ($inicio === '' && $fim === '') {
                    continue;
                }
                if (!self::hora($inicio) || !self::hora($fim)) {
                    $erros["horario.{$dia}"] = [t('horario.incompleto')];
                    continue 2;
                }
                if ($inicio >= $fim) {
                    $erros["horario.{$dia}"] = [t('horario.ordem')];
                    continue 2;
                }
                $intervalos[] = [$inicio, $fim];
            }

            sort($intervalos);
            for ($i = 1; $i < count($intervalos); $i++) {
                if ($intervalos[$i][0] < $intervalos[$i - 1][1]) {
                    $erros["horario.{$dia}"] = [t('horario.sobreposto')];
                }
            }
            if (count($intervalos) > self::MAXIMO_POR_DIA) {
                $erros["horario.{$dia}"] = [t('horario.demasiados', ['maximo' => self::MAXIMO_POR_DIA])];
            }
            $horario[$dia] = $intervalos;
        }
        if ($erros !== []) {
            throw new ErroValidacao($erros);
        }

        return $horario;
    }

    /**
     * @param list<array<string, mixed>> $linhas de horarios_posto
     * @return array<int, list<array{string, string}>>
     */
    public static function deLinhas(array $linhas): array
    {
        $horario = array_fill_keys(range(1, 7), []);
        foreach ($linhas as $linha) {
            $horario[(int) $linha['dia_semana']][] = [substr($linha['hora_inicio'], 0, 5), substr($linha['hora_fim'], 0, 5)];
        }

        return $horario;
    }

    /**
     * As partes do dia que estão nos dois horários.
     *
     * @param list<array{string, string}> $a
     * @param list<array{string, string}> $b
     * @return list<array{string, string}>
     */
    public static function cruzar(array $a, array $b): array
    {
        $comuns = [];
        foreach ($a as [$abre, $fecha]) {
            foreach ($b as [$inicio, $fim]) {
                if (max($abre, $inicio) < min($fecha, $fim)) {
                    $comuns[] = [max($abre, $inicio), min($fecha, $fim)];
                }
            }
        }
        sort($comuns);

        return $comuns;
    }

    /** @param list<array{string, string}> $intervalos */
    public static function texto(array $intervalos): string
    {
        return $intervalos === []
            ? t('horario.fechado')
            : implode(', ', array_map(static fn (array $i): string => "{$i[0]}–{$i[1]}", $intervalos));
    }

    private static function hora(mixed $texto): bool
    {
        return is_string($texto) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $texto) === 1;
    }
}
