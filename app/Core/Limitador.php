<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\ErroDominio;

/** Limites de pedidos por janela fixa, guardados na base para valerem em todos os servidores. */
final class Limitador
{
    public function __construct(private readonly Database $db, private readonly Config $config)
    {
    }

    /** Conta um pedido e lança 429 se passar do limite de config/limites.php. */
    public function contar(string $limite, string $quem): void
    {
        [$maximo, $janela] = $this->config->get("limites.{$limite}");
        $chave = hash('sha256', "{$limite}|{$quem}");

        // O expira_em é actualizado no fim porque o MySQL usa logo os valores novos nas atribuições seguintes.
        $this->db->executar(
            'INSERT INTO limites_pedidos (chave, contagem, expira_em) VALUES (?, 1, NOW() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE
               contagem = IF(expira_em <= NOW(), 1, contagem + 1),
               expira_em = IF(expira_em <= NOW(), NOW() + INTERVAL ? SECOND, expira_em)',
            [$chave, $janela, $janela],
        );
        $linha = $this->db->linha(
            'SELECT contagem, TIMESTAMPDIFF(SECOND, NOW(), expira_em) AS faltam FROM limites_pedidos WHERE chave = ?',
            [$chave],
        );

        if ($linha !== null && (int) $linha['contagem'] > $maximo) {
            $faltam = max(1, (int) $linha['faltam']);
            throw new ErroDominio(
                'MUITOS_PEDIDOS',
                t('erro.429', ['minutos' => (int) ceil($faltam / 60)]),
                429,
                null,
                ['Retry-After' => (string) $faltam],
            );
        }
    }
}
