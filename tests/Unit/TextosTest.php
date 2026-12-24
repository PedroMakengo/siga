<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class TextosTest extends TestCase
{
    /** Uma chave em falta aparecia no ecrã em vez do texto. */
    public function testTodasAsChavesUsadasExistem(): void
    {
        $raiz = dirname(__DIR__, 2);
        $textos = require "{$raiz}/lang/pt.php";
        $faltam = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/app", FilesystemIterator::SKIP_DOTS)) as $ficheiro) {
            preg_match_all("/\\bt\\('([a-z0-9_.]+)'/", (string) file_get_contents((string) $ficheiro), $usadas);
            foreach ($usadas[1] as $chave) {
                if (!isset($textos[$chave])) {
                    $faltam[] = $chave;
                }
            }
        }

        self::assertSame([], $faltam);
    }

    /** Um módulo importado e também posto num <script> corre duas vezes, e cada clique conta a dobrar. */
    public function testModulosImportadosNaoTemScriptProprio(): void
    {
        $raiz = dirname(__DIR__, 2);
        $importados = [];
        foreach (glob("{$raiz}/public/assets/js/*/*.js") ?: [] as $ficheiro) {
            preg_match_all("~^import .* from '\\.[^']*/([a-z]+\\.js)'~m", (string) file_get_contents($ficheiro), $m);
            array_push($importados, ...$m[1]);
        }
        self::assertContains('ui.js', $importados);

        $cabeca = (string) file_get_contents("{$raiz}/app/Views/components/cabeca.php");
        foreach (array_unique($importados) as $modulo) {
            self::assertStringNotContainsString("/{$modulo}'", $cabeca);
        }
    }
}
