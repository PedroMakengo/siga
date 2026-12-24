<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use App\Shared\Exceptions\ErroValidacao;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    #[DataProvider('casos')]
    public function testRegras(string $regra, mixed $valor, bool $valido): void
    {
        try {
            (new Validator())->validar(['campo' => $valor, 'outro' => 'abc'], ['campo' => $regra]);
            $aceite = true;
        } catch (ErroValidacao $erro) {
            self::assertArrayHasKey('campo', $erro->campos);
            $aceite = false;
        }
        self::assertSame($valido, $aceite);
    }

    /** @return iterable<string, array{string, mixed, bool}> */
    public static function casos(): iterable
    {
        yield 'obrigatório vazio' => ['obrigatorio', '  ', false];
        yield 'obrigatório com zero' => ['obrigatorio', '0', true];
        yield 'opcional vazio não valida o resto' => ['email', '', true];
        yield 'email mau' => ['email', 'nome@', false];
        yield 'array no lugar de texto' => ['obrigatorio|email', ['a'], false];
        yield 'min conta letras e não bytes' => ['min:3', 'ção', true];
        yield 'max' => ['max:2', 'abc', false];
        yield 'data que não existe' => ['data', '2026-02-30', false];
        yield 'data boa' => ['data', '2028-02-29', true];
        yield 'telemóvel sem indicativo' => ['telemovel', '923000000', false];
        yield 'telemóvel bom' => ['telemovel', '+244923000000', true];
        yield 'iguais' => ['igual:outro', 'abc', true];
        yield 'diferentes' => ['igual:outro', 'abd', false];
        yield 'termos por aceitar' => ['aceite', null, false];
        yield 'termos aceites' => ['aceite', true, true];
    }

    public function testDevolveSoOsCamposDeclaradosENaoMexeNaSenha(): void
    {
        $dados = ['nome' => ' Ana ', 'senha' => ' abc ', 'perfil_id' => 1];
        self::assertSame(
            ['nome' => 'Ana', 'senha' => ' abc '],
            (new Validator())->validar($dados, ['nome' => 'obrigatorio', 'senha' => 'obrigatorio']),
        );
    }
}
