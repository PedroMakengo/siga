<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Shared\Sms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SmsTest extends TestCase
{
    /** @param list<string> $letras */
    #[DataProvider('textos')]
    public function testContaOsSmsQueOTextoOcupa(string $texto, int $caracteres, int $partes, array $letras): void
    {
        self::assertSame(['caracteres' => $caracteres, 'partes' => $partes, 'letras' => $letras], Sms::contar($texto));
    }

    /** @return array<string, array{string, int, int, list<string>}> */
    public static function textos(): array
    {
        return [
            'cabe em um' => [str_repeat('a', 160), 160, 1, []],
            'passa para dois' => [str_repeat('a', 161), 161, 2, []],
            'dois cheios' => [str_repeat('a', 306), 306, 2, []],
            'três' => [str_repeat('a', 307), 307, 3, []],
            'à e é são do alfabeto GSM' => ['às é', 4, 1, []],
            'o euro ocupa dois lugares' => [str_repeat('€', 80) . 'a', 161, 2, []],
            'ç e ã obrigam a Unicode' => ['ção' . str_repeat('a', 67), 70, 1, ['ç', 'ã']],
            'Unicode em dois' => ['ã' . str_repeat('a', 70), 71, 2, ['ã']],
            'um emoji ocupa dois lugares' => ['🙂', 2, 1, ['🙂']],
            'vazio' => ['', 0, 1, []],
        ];
    }
}
