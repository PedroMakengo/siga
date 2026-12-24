<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\ErroValidacao;
use App\Shared\SenhasComuns;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Regras por campo: `['email' => 'obrigatorio|email|max:150']`.
 * Devolve só os campos declarados, com os textos sem espaços nas pontas.
 */
final class Validator
{
    /**
     * @param array<string, mixed> $dados
     * @param array<string, string> $regras
     * @return array<string, mixed>
     */
    public function validar(array $dados, array $regras): array
    {
        $limpos = [];
        $erros = [];

        foreach ($regras as $campo => $lista) {
            $valor = $dados[$campo] ?? null;
            // As senhas ficam exactamente como foram escritas.
            if (is_string($valor) && !str_starts_with($campo, 'senha')) {
                $valor = trim($valor);
            }
            $vazio = $valor === null || $valor === '' || $valor === [];
            $limpos[$campo] = $vazio ? null : $valor;

            foreach (explode('|', $lista) as $regra) {
                [$nome, $arg] = array_pad(explode(':', $regra, 2), 2, '');
                if ($vazio && !in_array($nome, ['obrigatorio', 'aceite'], true)) {
                    continue;
                }
                if (!$this->cumpre($nome, $arg, $valor, $dados, $vazio)) {
                    $erros[$campo][] = t("validacao.{$nome}", ['arg' => str_replace(',', ' e ', $arg)]);
                    break;
                }
            }
        }

        if ($erros !== []) {
            throw new ErroValidacao($erros);
        }

        return $limpos;
    }

    /** @param array<string, mixed> $dados */
    private function cumpre(string $regra, string $arg, mixed $valor, array $dados, bool $vazio): bool
    {
        $texto = is_scalar($valor) ? (string) $valor : null;

        return match ($regra) {
            'obrigatorio' => !$vazio,
            'aceite' => in_array($valor, [true, 1, '1', 'on', 'true'], true),
            'texto' => is_string($valor),
            'inteiro' => $texto !== null && filter_var($texto, FILTER_VALIDATE_INT) !== false,
            'email' => $texto !== null && filter_var($texto, FILTER_VALIDATE_EMAIL) !== false,
            'min' => $texto !== null && mb_strlen($texto) >= (int) $arg,
            'max' => $texto !== null && mb_strlen($texto) <= (int) $arg,
            'em' => $texto !== null && in_array($texto, explode(',', $arg), true),
            'igual' => $valor === ($dados[$arg] ?? null),
            'data' => $texto !== null && self::dataValida($texto),
            'entre' => self::entre($texto, $arg),
            'codigo_posto' => $texto !== null && preg_match('/^[A-Z0-9]{3,10}$/D', $texto) === 1,
            'codigo_servico' => $texto !== null && strlen($texto) <= 20 && preg_match('/^[A-Z0-9]+(-[A-Z0-9]+)*$/D', $texto) === 1,
            'letra' => $texto !== null && preg_match('/^[A-Z]$/D', $texto) === 1,
            'mes' => $texto !== null && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D', $texto) === 1,
            'data_hora' => $texto !== null && preg_match('/^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3]):[0-5]\d$/D', $texto, $m) === 1 && self::dataValida($m[1]),
            'fuso' => in_array($valor, DateTimeZone::listIdentifiers(), true),
            'provincia' => in_array($valor, require dirname(__DIR__, 2) . '/config/provincias.php', true),
            'passado' => $texto !== null && $texto >= '1900-01-01' && $texto < date('Y-m-d'),
            'senha' => $texto !== null && preg_match('/\p{L}/u', $texto) === 1 && preg_match('/\d/', $texto) === 1
                && !SenhasComuns::contem($texto),
            'telemovel' => $texto !== null && preg_match('/^\+[1-9]\d{7,14}$/', $texto) === 1,
            default => throw new InvalidArgumentException("Regra de validação desconhecida: {$regra}"),
        };
    }

    private static function entre(?string $texto, string $limites): bool
    {
        [$minimo, $maximo] = explode(',', $limites);

        return $texto !== null && preg_match('/^-?\d+(\.\d+)?$/D', $texto) === 1 && $texto >= (float) $minimo && $texto <= (float) $maximo;
    }

    private static function dataValida(string $texto): bool
    {
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);

        return $data !== false && $data->format('Y-m-d') === $texto;
    }
}
