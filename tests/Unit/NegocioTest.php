<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Tradutor;
use PHPUnit\Framework\TestCase;

/** Tipos de estabelecimento (SDD 16): cada um pode ter palavras suas, que não podem inventar chaves nem perder variáveis. */
final class NegocioTest extends TestCase
{
    private string $raiz;

    protected function setUp(): void
    {
        $this->raiz = dirname(__DIR__, 2);
    }

    public function testPalavrasDeCadaTipoTrocamTextosQueExistemComAsMesmasVariaveis(): void
    {
        $comuns = require "{$this->raiz}/lang/pt.php";
        foreach (glob("{$this->raiz}/lang/tipos/*.php") ?: [] as $ficheiro) {
            self::assertArrayHasKey(basename($ficheiro, '.php'), require "{$this->raiz}/config/tipos.php");
            $textos = require $ficheiro;
            self::assertSame([], array_keys(array_diff_key($textos, $comuns)));
            foreach ($textos as $chave => $texto) {
                self::assertSame(self::variaveis('/\{\w+\}/', $comuns[$chave]), self::variaveis('/\{\w+\}/', $texto), $chave);
            }
        }
    }

    public function testCadaTipoTemNomeEIcone(): void
    {
        $comuns = require "{$this->raiz}/lang/pt.php";
        foreach (require "{$this->raiz}/config/tipos.php" as $tipo => ['icone' => $icone]) {
            self::assertArrayHasKey("tipo.{$tipo}", $comuns);
            self::assertFileExists("{$this->raiz}/app/Views/icones/{$icone}.svg");
        }
    }

    public function testNasClinicasNadaFalaDePostosBalcoesOuUtentes(): void
    {
        foreach (require "{$this->raiz}/lang/tipos/saude.php" as $chave => $texto) {
            if ($chave !== 'aparelho.fora') { // "fora de serviço"
                self::assertDoesNotMatchRegularExpression('/\b(utentes?|postos?|balc(ão|ões|ao)|serviços?|estabelecimentos?|BI|bilhete)\b/iu', (string) preg_replace('/\{\w+\}/', '', $texto), (string) $chave);
            }
        }
    }

    /** Um utente vê vários tipos: os textos comuns não podem falar só de postos. */
    public function testTextosComunsServemATodos(): void
    {
        foreach (require "{$this->raiz}/lang/pt.php" as $chave => $texto) {
            if ($chave !== 'inicio.exemplo_posto') {
                self::assertDoesNotMatchRegularExpression('/\bpostos?\b/iu', (string) preg_replace('/\{\w+\}/', '', $texto), (string) $chave);
            }
        }
    }

    public function testUsarTrocaAsPalavrasEVoltaAtras(): void
    {
        $t = new Tradutor(['marcar.posto' => 'Estabelecimento', 'app.nome' => 'SIGA'], "{$this->raiz}/lang/tipos");
        $t->usar('saude');
        self::assertSame(['Clínica', 'SIGA'], [$t->texto('marcar.posto'), $t->texto('app.nome')]);
        foreach (['beleza', '../pt', null] as $tipo) {
            $t->usar($tipo);
            self::assertSame('Estabelecimento', $t->texto('marcar.posto'));
        }
    }

    public function testMensagensServemATodosENaoDizemOServicoOndeSePodeLer(): void
    {
        foreach (require "{$this->raiz}/config/modelos.php" as $chave => $modelo) {
            $tudo = implode(' ', [...($modelo['EMAIL'] ?? []), $modelo['SMS'] ?? '']);
            self::assertStringNotContainsString('{{servico}}', ($modelo['EMAIL'][0] ?? '') . ($modelo['SMS'] ?? ''), $chave);
            self::assertDoesNotMatchRegularExpression('/\bpostos?\b/iu', (string) preg_replace('/\{\{\w+\}\}/', '', $tudo), $chave);
            foreach ($modelo['obrigatorias'] as $variavel) {
                self::assertStringContainsString("{{{$variavel}}}", $tudo, $chave);
            }
        }
    }

    public function testCadaDemonstracaoTemTudoLigado(): void
    {
        $postos = [];
        foreach (glob("{$this->raiz}/database/seeds/demo/*.php") ?: [] as $ficheiro) {
            $demo = require $ficheiro;
            $codigos = array_column($demo['servicos'], 1);
            array_push($postos, ...array_column($demo['postos'], 0));

            self::assertArrayHasKey($demo['tipo'], require "{$this->raiz}/config/tipos.php");
            self::assertSame([], array_diff(array_column($demo['servicos'], 0), array_keys($demo['categorias'])));
            self::assertEqualsCanonicalizing($codigos, array_values(array_unique(array_merge(...array_values($demo['balcoes'])))));
            self::assertCount(count($codigos), array_unique(array_column($demo['servicos'], 2)), 'cada serviço tem a sua letra');
            foreach ($demo['categorias'] as $icone) {
                self::assertFileExists("{$this->raiz}/app/Views/icones/{$icone}.svg");
            }
        }
        self::assertCount(count($postos), array_unique($postos));
    }

    /** @return list<string> */
    private static function variaveis(string $padrao, string $texto): array
    {
        preg_match_all($padrao, $texto, $m);
        sort($m[0]);

        return $m[0];
    }
}
