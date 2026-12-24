<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Exceptions\ErroValidacao;

/**
 * Retratos dos médicos, em storage/fotografias. A imagem recebida é sempre desenhada de novo: do ficheiro
 * original não fica nada, nem dados escondidos (o local onde foi tirada, por exemplo).
 */
final class Fotografia
{
    private const LADO = 320;
    private const MAXIMO = 700_000;

    /** @param string $dados "data:image/…;base64,…", já cortada pelo browser. @return string nome do ficheiro */
    public static function guardar(string $dados): string
    {
        $binario = preg_match('#^data:image/(?:jpeg|png|webp);base64,([A-Za-z0-9+/]+=*)$#D', $dados, $partes) === 1 ? base64_decode($partes[1], true) : false;
        $medidas = $binario === false || strlen($binario) > self::MAXIMO ? false : @getimagesizefromstring($binario);
        // As medidas lêem-se antes de abrir: uma imagem pequena no disco pode ocupar gigabytes na memória.
        $original = $medidas === false || max($medidas[0], $medidas[1]) > 2000 || min($medidas[0], $medidas[1]) < 40 ? false : @imagecreatefromstring($binario);
        if ($original === false) {
            throw new ErroValidacao(['fotografia' => [t('medico.fotografia_invalida')]]);
        }

        $lado = min(imagesx($original), imagesy($original));
        $retrato = imagecreatetruecolor(self::LADO, self::LADO);
        imagefill($retrato, 0, 0, (int) imagecolorallocate($retrato, 255, 255, 255));
        imagecopyresampled($retrato, $original, 0, 0, intdiv(imagesx($original) - $lado, 2), intdiv(imagesy($original) - $lado, 2), self::LADO, self::LADO, $lado, $lado);
        if (!is_dir(self::pasta())) {
            mkdir(self::pasta(), 0775, true);
        }
        $nome = bin2hex(random_bytes(16));
        imagejpeg($retrato, self::pasta() . "/{$nome}.jpg", 85);

        return $nome;
    }

    /** O conteúdo, ou null se já não existir. @param string $nome 32 caracteres hexadecimais */
    public static function ler(string $nome): ?string
    {
        $ficheiro = self::pasta() . "/{$nome}.jpg";

        return preg_match('/^[a-f0-9]{32}$/D', $nome) === 1 && is_file($ficheiro) ? (string) file_get_contents($ficheiro) : null;
    }

    public static function apagar(string $nome): void
    {
        if (self::ler($nome) !== null) {
            unlink(self::pasta() . "/{$nome}.jpg");
        }
    }

    private static function pasta(): string
    {
        return dirname(__DIR__, 2) . '/storage/fotografias';
    }
}
