<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Config;
use App\Core\View;
use App\Modules\Admin\Services\ParametroService;
use App\Shared\Pdf;
use DateTimeImmutable;
use DateTimeZone;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use RuntimeException;

/** Código QR, comprovativo em PDF e ficheiro de calendário de uma marcação (RF-12, SDD 07 §7.6). */
final class ComprovativoService
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly ParametroService $parametros,
    ) {
    }

    /** Conteúdo do QR: o código e uma assinatura. Nunca dados pessoais. */
    public function conteudoQr(string $codigo): string
    {
        $chave = (string) $this->config->get('app.chave');
        if ($chave === '') {
            throw new RuntimeException('Falta APP_CHAVE no .env.');
        }

        return "{$codigo}." . substr(hash_hmac('sha256', "qr|{$codigo}", $chave), 0, 16);
    }

    /** Imagem do QR como data URI, para um <img>. */
    public function qr(string $codigo): string
    {
        return (new SvgWriter())->write(new QrCode($this->conteudoQr($codigo), size: 240, margin: 8))->getDataUri();
    }

    /** @param array<string, mixed> $marcacao linha do MarcacaoRepository */
    public function pdf(array $marcacao): string
    {
        return Pdf::criar($this->view->pagina('marcacoes/comprovativo', ['m' => $marcacao, 'instrucao' => $this->instrucao($marcacao), 'qr' => $this->qr((string) $marcacao['codigo'])], null));
    }

    /** @param array<string, mixed> $marcacao */
    public function calendario(array $marcacao): string
    {
        $inicio = new DateTimeImmutable("{$marcacao['data']} {$marcacao['hora']}", new DateTimeZone($marcacao['fuso_horario']));
        $utc = static fn (DateTimeImmutable $d): string => $d->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $linhas = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//SIGA//Marcacoes//PT',
            'BEGIN:VEVENT',
            "UID:{$marcacao['codigo']}@" . parse_url((string) $this->config->get('app.url'), PHP_URL_HOST),
            'DTSTAMP:' . $utc(new DateTimeImmutable()),
            'SEQUENCE:' . (int) $marcacao['reagendamentos'],
            'DTSTART:' . $utc($inicio),
            'DTEND:' . $utc($inicio->modify("+{$marcacao['duracao_min']} minutes")),
            'SUMMARY:' . self::escapar("{$marcacao['servico']} ({$marcacao['codigo']})"),
            'LOCATION:' . self::escapar("{$marcacao['posto']}, {$marcacao['morada']}, {$marcacao['municipio']}"),
            'DESCRIPTION:' . self::escapar($this->instrucao($marcacao)),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode('', array_map(self::dobrar(...), $linhas));
    }

    /** @param array<string, mixed> $marcacao */
    private function instrucao(array $marcacao): string
    {
        return t('comprovativo.instrucao', ['minutos' => $this->parametros->inteiro('tolerancia_atraso_min', (int) $marcacao['posto_id'])]);
    }

    private static function escapar(string $texto): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $texto);
    }

    /** O formato só permite 75 bytes por linha: o resto continua na seguinte, com um espaço. */
    private static function dobrar(string $linha): string
    {
        $partes = [];
        while (strlen($linha) > 74) {
            $partes[] = $parte = mb_strcut($linha, 0, 74, 'UTF-8');
            $linha = substr($linha, strlen($parte));
        }

        return implode("\r\n ", [...$partes, $linha]) . "\r\n";
    }
}
