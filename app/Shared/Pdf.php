<?php

declare(strict_types=1);

namespace App\Shared;

use Dompdf\Dompdf;
use Dompdf\Options;

/** HTML para PDF em A4. Não lê ficheiros nem endereços de fora. */
final class Pdf
{
    public static function criar(string $html, string $orientacao = 'portrait'): string
    {
        $pasta = dirname(__DIR__, 2) . '/storage/pdf';
        $opcoes = new Options();
        $opcoes->setIsRemoteEnabled(false);
        $opcoes->setIsPhpEnabled(false);
        $opcoes->setDefaultFont('DejaVu Sans');
        $opcoes->setFontDir($pasta);
        $opcoes->setFontCache($pasta);
        $opcoes->setTempDir($pasta);

        $pdf = new Dompdf($opcoes);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $orientacao);
        $pdf->render();
        // Fora da página, só no documento todo se sabe quantas são.
        $tela = $pdf->getCanvas();
        if ($tela->get_page_count() > 1) {
            $tela->page_text($tela->get_width() - 70, $tela->get_height() - 30, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.35, 0.35, 0.35]);
        }

        return (string) $pdf->output();
    }
}
