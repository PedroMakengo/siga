<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Canais;

use App\Core\Config;
use RuntimeException;

/** Modo de simulação: escreve a mensagem num ficheiro, em vez de a enviar. */
final class MensagensLocais
{
    public function __construct(private readonly Config $config)
    {
    }

    public function gravar(string $canal, string $destino, string $texto): void
    {
        // Fora do ambiente local, isto deixaria códigos e links de acesso num ficheiro.
        if (!$this->config->local()) {
            throw new RuntimeException("O canal {$canal} está em modo de simulação, que só é permitido em ambiente local.");
        }
        file_put_contents(
            dirname(__DIR__, 4) . '/storage/logs/mensagens.log',
            '[' . date('Y-m-d H:i:s') . "] {$canal} para {$destino}\n{$texto}\n\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}
