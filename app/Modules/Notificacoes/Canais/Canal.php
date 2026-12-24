<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Canais;

interface Canal
{
    /**
     * Lança uma excepção se a mensagem não for aceite.
     *
     * @param array<string, array{string, string}> $anexos nome do ficheiro => [tipo, conteúdo]
     */
    public function enviar(string $destino, string $assunto, string $corpo, array $anexos = []): void;
}
