<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Services;

use App\Core\Database;
use Psr\Log\LoggerInterface;
use Throwable;

/** Verificações para a monitorização externa (RNF-14, SDD 11 §11.5). */
final class SaudeService
{
    private const DISCO_MINIMO_BYTES = 500 * 1024 * 1024;
    private const ATRASO_MAXIMO_MIN = 30;

    public function __construct(private readonly Database $db, private readonly LoggerInterface $log)
    {
    }

    /** @return array<string, bool> sem pormenores, porque a página é pública */
    public function verificar(): array
    {
        $armazenamento = dirname(__DIR__, 4) . '/storage';

        return [
            'base_de_dados' => $this->tentar(fn (): bool => (int) $this->db->valor('SELECT 1') === 1),
            'notificacoes' => $this->tentar(fn (): bool => (int) $this->db->valor(
                "SELECT COUNT(*) FROM notificacoes
                  WHERE estado = 'PENDENTE'
                    AND COALESCE(proxima_tentativa_em, criado_em) < NOW() - INTERVAL " . self::ATRASO_MAXIMO_MIN . ' MINUTE',
            ) === 0),
            'disco' => (float) disk_free_space($armazenamento) > self::DISCO_MINIMO_BYTES,
            'escrita' => is_writable("{$armazenamento}/logs") && is_writable("{$armazenamento}/cache"),
        ];
    }

    /** @param callable(): bool $verificacao */
    private function tentar(callable $verificacao): bool
    {
        try {
            return $verificacao();
        } catch (Throwable $erro) {
            $this->log->error('Falhou uma verificação de saúde', ['erro' => $erro->getMessage()]);

            return false;
        }
    }
}
