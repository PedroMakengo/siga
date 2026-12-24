<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use App\Shared\Destino;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Formatos;
use App\Shared\Senha;
use App\Shared\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AcessoTest extends TestCase
{
    /** Valores da RFC 6238, anexo B (SHA-1), com os últimos 6 dígitos. */
    public function testTotpSegueARfc6238(): void
    {
        $segredo = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $hora => $codigo) {
            self::assertSame($codigo, Totp::codigo($segredo, intdiv($hora, 30)));
        }
    }

    public function testTotpAceitaUmPassoDeDesvioENaoDois(): void
    {
        $segredo = Totp::novoSegredo();
        $agora = 1_800_000_000;
        $passo = intdiv($agora, 30);
        self::assertSame($passo - 1, Totp::verificar($segredo, Totp::codigo($segredo, $passo - 1), $agora));
        self::assertNull(Totp::verificar($segredo, Totp::codigo($segredo, $passo - 3), $agora));
        self::assertNull(Totp::verificar($segredo, '', $agora));
    }

    #[DataProvider('destinos')]
    public function testDestinoDepoisDoLoginFicaSempreNoSite(mixed $pedido, bool $aceite): void
    {
        self::assertSame($aceite ? $pedido : '/siga/', Destino::seguro($pedido, '/siga', '/siga/'));
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function destinos(): iterable
    {
        yield 'página do site' => ['/siga/conta/perfil?x=1', true];
        yield 'outro site' => ['https://mau.test/', false];
        yield 'sem protocolo' => ['//mau.test/siga/', false];
        yield 'barra invertida' => ['/\\mau.test', false];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'outra aplicação do servidor' => ['/outra', false];
        yield 'nome parecido' => ['/sigamau/', false];
        yield 'sair da pasta' => ['/siga/../outra', false];
        yield 'mudança de linha' => ["/siga/\r\nX: 1", false];
        yield 'lista' => [['x'], false];
    }

    public function testNaInstalacaoNaRaizTambemRecusaOutrosSites(): void
    {
        self::assertSame('/', Destino::seguro('//mau.test', '', '/'));
        self::assertSame('/conta/perfil', Destino::seguro('/conta/perfil', '', '/'));
    }

    public function testFormatos(): void
    {
        self::assertSame('+244923000000', Formatos::telemovel('923 000 000'));
        self::assertSame('+351912345678', Formatos::telemovel('00351 912-345-678'));
        self::assertSame('001234567LA042', Formatos::documento(' 001234567 la 042'));
        self::assertSame('Edge em Windows', Formatos::aparelho('Mozilla/5.0 (Windows NT 10.0) Chrome/140 Safari/537 Edg/140'));
        self::assertSame('Browser', Formatos::aparelho(''));
    }

    public function testSenhasComunsOuSemNumerosSaoRecusadas(): void
    {
        foreach (['Angola2026', 'soletrassemnumero', '1234567890'] as $senha) {
            try {
                (new Validator())->validar(['s' => $senha], ['s' => 'senha']);
                self::fail("Aceitou {$senha}");
            } catch (ErroValidacao) {
            }
        }
        (new Validator())->validar(['s' => 'cadeira7azul'], ['s' => 'senha']);
        self::assertTrue(Senha::confere('cadeira7azul', Senha::hash('cadeira7azul')));
    }
}
