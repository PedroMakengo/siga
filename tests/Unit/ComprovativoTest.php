<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\App;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Shared\Formatos;
use PHPUnit\Framework\TestCase;

final class ComprovativoTest extends TestCase
{
    public function testQrTemCodigoEAssinaturaSemDadosPessoais(): void
    {
        $servico = App::contentor()->get(ComprovativoService::class);
        $conteudo = $servico->conteudoQr('LDA01-2612-7F3K');
        self::assertMatchesRegularExpression('/^LDA01-2612-7F3K\.[0-9a-f]{16}$/', $conteudo);
        self::assertNotSame(substr($conteudo, -16), substr($servico->conteudoQr('LDA01-2612-7F3J'), -16));
        self::assertStringStartsWith('data:image/svg+xml;base64,', $servico->qr('LDA01-2612-7F3K'));
    }

    public function testDocumentoMeioEscondido(): void
    {
        self::assertSame('00*******LA042', Formatos::documentoOculto('001234567LA042'));
        self::assertSame('N1****56', Formatos::documentoOculto('N1234556'));
        self::assertSame('****', Formatos::documentoOculto('A12'));
    }

    public function testSmsSemAcentosEDataPorExtenso(): void
    {
        self::assertSame('Emissao de Certidao - "Nao"', Formatos::semAcentos('Emissão de Certidão — «Não»'));
        self::assertSame('Segunda, 21/12/2026', Formatos::dia('2026-12-21'));
    }
}
