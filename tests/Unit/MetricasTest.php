<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Metricas\Services\Grafico;
use App\Modules\Metricas\Services\Indicadores;
use App\Shared\EscritorCsv;
use App\Shared\EscritorXlsx;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** Fórmulas dos indicadores, gráficos e ficheiros exportados. */
final class MetricasTest extends TestCase
{
    public function testSemDadosNaoDividePorZero(): void
    {
        $kpi = Indicadores::calcular([]);
        self::assertSame(array_keys(Indicadores::LISTA), array_keys($kpi));
        self::assertSame([0.0, null, null, null, 0.0], [$kpi['atendimentos'], $kpi['espera'], $kpi['faltas'], $kpi['satisfacao'], $kpi['procura']]);
        // Só marcações por atender: ainda não há taxa de faltas.
        self::assertNull(Indicadores::calcular(['marcacoes' => 3, 'por_atender' => 3])['faltas']);
    }

    public function testPercentil(): void
    {
        self::assertNull(Indicadores::percentil([], 90));
        self::assertSame(7, Indicadores::percentil([7 => 1], 90));
        self::assertSame(9, Indicadores::percentil(array_fill(1, 10, 1), 90));
        self::assertSame(2, Indicadores::percentil([60 => 1, 2 => 9], 90));
        self::assertSame(60, Indicadores::percentil([60 => 2, 2 => 9], 90));
    }

    public function testMetas(): void
    {
        self::assertTrue(Indicadores::cumpre('espera', 20.04), 'compara o valor mostrado');
        self::assertFalse(Indicadores::cumpre('espera', 20.1));
        self::assertSame([false, true, false], [Indicadores::cumpre('ocupacao', 79.0), Indicadores::cumpre('ocupacao', 80.0), Indicadores::cumpre('ocupacao', 96.0)]);
        self::assertNull(Indicadores::cumpre('atendimentos', 5.0));
        self::assertNull(Indicadores::cumpre('espera', null));
        self::assertSame(['–', "12,5\u{A0}%"], [Indicadores::texto('faltas', null), Indicadores::texto('faltas', 12.5)]);
    }

    public function testGraficosSaoSvgValido(): void
    {
        $svgs = [
            Grafico::colunas(['a', '<b>'], ['Um & dois' => [1, 0], 'Outro' => [3, null]]),
            Grafico::colunas(['a'], ['Um' => [0]]),
            Grafico::colunas(['a', 'b'], ['Um' => [5, 2], 'Dois' => [1, 1]], 'numero', true),
            Grafico::linhas(['a', 'b', 'c'], ['Um' => [1.5, null, 3.0]], 'min'),
            Grafico::linhas([], []),
            Grafico::calor(['Segunda'], ['8h', '9h'], [[0, 4]]),
        ];
        foreach ($svgs as $svg) {
            self::assertNotFalse(simplexml_load_string($svg), $svg);
            self::assertStringNotContainsString('style=', $svg, 'a CSP não deixa');
            self::assertDoesNotMatchRegularExpression('/NAN|INF/', $svg);
        }
        self::assertStringContainsString('data-dica="&lt;b&gt;', $svgs[0]);
    }

    public function testXlsxAbreETemOsTipos(): void
    {
        $caminho = (string) tempnam(sys_get_temp_dir(), 'siga');
        $x = new EscritorXlsx($caminho);
        $x->folha('Folha/1', ['Nome' => 20, 'Quando' => 12, 'Valor' => 9]);
        $x->linha(["João <&> \x01", new DateTimeImmutable('2026-03-10 00:00'), 1.5]);
        $x->linha(['=1+1', new DateTimeImmutable('2026-03-10 12:00'), null]);
        $x->folha('Vazia', ['A' => 5]);
        $x->fechar();
        $zip = new ZipArchive();
        self::assertTrue($zip->open($caminho));
        $partes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string) $zip->getNameIndex($i);
            $partes[$nome] = (string) $zip->getFromIndex($i);
            self::assertNotFalse(simplexml_load_string($partes[$nome]), $nome);
        }
        $zip->close();
        unlink($caminho);
        self::assertCount(2, preg_grep('#^xl/worksheets/#', array_keys($partes)) ?: []);
        $folha = $partes['xl/worksheets/sheet1.xml'];
        self::assertStringContainsString('João &lt;&amp;&gt;', $folha);
        self::assertStringContainsString('46091', $folha, 'data em número de série');
        self::assertStringContainsString('46091.5', $folha);
        self::assertStringNotContainsString('<f>', $folha, 'nunca uma fórmula');
    }

    public function testCsvNaoExecutaFormulas(): void
    {
        $caminho = (string) tempnam(sys_get_temp_dir(), 'siga');
        $csv = new EscritorCsv($caminho);
        $csv->linha(['=HYPERLINK("x")', '+244923', 'Olá; "mundo"', 1.5, -2, null]);
        $csv->fechar();
        $texto = (string) file_get_contents($caminho);
        unlink($caminho);
        self::assertStringStartsWith("\u{FEFF}", $texto);
        self::assertStringContainsString("'=HYPERLINK", $texto);
        self::assertStringContainsString('"Olá; ""mundo"""', $texto);
        self::assertStringContainsString('1,5;-2;', $texto);
    }
}
