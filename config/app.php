<?php

declare(strict_types=1);

$url = rtrim(env('APP_URL', 'http://localhost/agendamento-inteligente'), '/');

return [
    'nome' => env('APP_NOME', 'SIGA'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG'), FILTER_VALIDATE_BOOL),
    'url' => $url,
    // Caminho onde a aplicação está instalada: '' na raiz do domínio.
    'base' => rtrim((string) parse_url($url, PHP_URL_PATH), '/'),
    // Assina os códigos QR. Em local há um valor fixo, para não ser preciso configurar nada.
    'chave' => env('APP_CHAVE') ?: (env('APP_ENV') === 'local' ? 'siga-so-para-desenvolvimento' : ''),
    'fuso' => env('APP_FUSO', 'Africa/Luanda'),
];
