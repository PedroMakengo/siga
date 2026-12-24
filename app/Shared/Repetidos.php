<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Exceptions\ErroValidacao;
use PDOException;

/** Traduz a falha de um índice único num erro no campo certo. */
final class Repetidos
{
    /**
     * @template T
     * @param array<string, array{string, string}> $indices índice => [campo, chave do texto]
     * @param callable(): T $accao
     * @return T
     */
    public static function traduzir(array $indices, callable $accao): mixed
    {
        try {
            return $accao();
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? null) === 1062) {
                foreach ($indices as $indice => [$campo, $texto]) {
                    if (str_contains($erro->getMessage(), $indice)) {
                        throw new ErroValidacao([$campo => [t($texto)]]);
                    }
                }
            }
            throw $erro;
        }
    }
}
