<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Canais;

use App\Core\Config;
use RuntimeException;

/**
 * SMS por um fornecedor com API HTTP: POST em JSON, com a chave no cabeçalho Authorization.
 * O endereço e os nomes dos campos vêm do .env. Se o fornecedor escolhido (decisão D8) não funcionar assim, só muda este ficheiro.
 */
final class SmsCanal implements Canal
{
    public function __construct(private readonly Config $config, private readonly MensagensLocais $local)
    {
    }

    public function enviar(string $destino, string $assunto, string $corpo, array $anexos = []): void
    {
        $c = (array) $this->config->get('sms');
        if ($c['driver'] !== 'http') {
            $this->local->gravar('SMS', $destino, $corpo);

            return;
        }

        $fluxo = @fopen($c['url'], 'r', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\nAuthorization: Bearer {$c['chave']}",
            'content' => json_encode([
                $c['campos']['destino'] => $destino,
                $c['campos']['remetente'] => $c['remetente'],
                $c['campos']['texto'] => $corpo,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'timeout' => 15,
            'follow_location' => 0, // a chave não pode seguir para outro endereço
            'ignore_errors' => true,
        ]]));
        if ($fluxo === false) {
            throw new RuntimeException('O fornecedor de SMS não respondeu.');
        }
        $estado = (int) (explode(' ', stream_get_meta_data($fluxo)['wrapper_data'][0] ?? '')[1] ?? 0);
        $resposta = (string) stream_get_contents($fluxo, 1000);
        fclose($fluxo);
        if ($estado < 200 || $estado > 299) {
            throw new RuntimeException("O fornecedor de SMS respondeu {$estado}: " . mb_substr(mb_scrub($resposta), 0, 200));
        }
    }
}
