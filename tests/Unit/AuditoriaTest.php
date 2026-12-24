<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Auditoria\Services\ConsultaAuditoria;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class AuditoriaTest extends TestCase
{
    /** Uma acção esquecida aparecia em código no ecrã e não se podia filtrar. */
    public function testTodasAsAccoesRegistadasEstaoNaConsulta(): void
    {
        $raiz = dirname(__DIR__, 2);
        $textos = require "{$raiz}/lang/pt.php";
        $conhecidas = array_merge(...array_values(ConsultaAuditoria::ACCOES));
        self::assertSame($conhecidas, array_values(array_unique($conhecidas)));
        foreach ($conhecidas as $accao) {
            self::assertArrayHasKey("accao.{$accao}", $textos);
        }
        foreach (array_keys(ConsultaAuditoria::ACCOES) as $entidade) {
            self::assertArrayHasKey("auditoria.de_{$entidade}", $textos);
        }

        $faltam = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/app/Modules", FilesystemIterator::SKIP_DOTS)) as $ficheiro) {
            preg_match_all("/registar(?:Diferencas)?\\([^;]*?'([a-z_]+\\.[a-z_]+)'(?: : '([a-z_]+\\.[a-z_]+)')?/", (string) file_get_contents((string) $ficheiro), $usadas);
            array_push($faltam, ...array_diff(array_filter([...$usadas[1], ...$usadas[2]]), $conhecidas));
        }
        self::assertSame([], $faltam);
    }
}
