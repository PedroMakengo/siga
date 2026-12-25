<?php

declare(strict_types=1);

namespace App\Shared;

use DateTimeImmutable;

/** Normaliza o que as pessoas escrevem e prepara valores para mostrar. */
final class Formatos
{
    /** 923 000 000 → +244923000000 */
    public static function telemovel(string $texto): string
    {
        $limpo = (string) preg_replace('/[\s().-]+/', '', $texto);
        if (preg_match('/^9\d{8}$/', $limpo) === 1) {
            return '+244' . $limpo;
        }

        return (string) preg_replace('/^00/', '+', $limpo);
    }

    public static function documento(string $texto): string
    {
        return mb_strtoupper((string) preg_replace('/[\s.-]+/', '', $texto));
    }

    /** O serviço e, se houver, o médico: "Consulta de cardiologia · Dr.ª Ana Kiala". @param array<string, mixed> $linha com `servico` e `medico` */
    public static function consulta(array $linha): string
    {
        return $linha['servico'] . (($linha['medico'] ?? null) === null ? '' : " · {$linha['medico']}");
    }

    /** 2026-12-21 → Segunda, 21/12/2026 */
    public static function dia(string $data): string
    {
        $dia = new DateTimeImmutable($data);

        return t("dia.{$dia->format('N')}") . ', ' . $dia->format('d/m/Y');
    }

    /** Documento meio escondido, para papéis que outras pessoas podem ver: 00*******LA042 */
    public static function documentoOculto(?string $documento): string
    {
        if ($documento === null) {
            return t('utente.sem_documento');
        }
        $fim = strlen($documento) >= 12 ? 5 : 2;

        return strlen($documento) <= 4 ? '****' : substr($documento, 0, 2) . str_repeat('*', strlen($documento) - 2 - $fim) . substr($documento, -$fim);
    }

    /** +244923000123 → *********0123 */
    public static function telemovelOculto(string $telemovel): string
    {
        return str_repeat('*', max(0, strlen($telemovel) - 4)) . substr($telemovel, -4);
    }

    public static function semAcentos(string $texto): string
    {
        return strtr($texto, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O',
            'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C', '—' => '-', '–' => '-', '«' => '"', '»' => '"', 'º' => 'o', 'ª' => 'a']);
    }

    /** "Chrome em Windows", para a lista de sessões. */
    public static function aparelho(string $userAgent): string
    {
        $procurar = static function (array $nomes) use ($userAgent): ?string {
            foreach ($nomes as $marca => $nome) {
                if (str_contains($userAgent, $marca)) {
                    return $nome;
                }
            }

            return null;
        };
        // A ordem conta: o Edge também se apresenta como Chrome, e o Chrome como Safari.
        $browser = $procurar(['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $sistema = $procurar(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'Linux' => 'Linux']);

        return ($browser ?? 'Browser') . ($sistema === null ? '' : " em {$sistema}");
    }
}
