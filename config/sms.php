<?php

declare(strict_types=1);

return [
    // log (só em local) | http
    'driver' => env('SMS_DRIVER', 'log'),
    'url' => env('SMS_URL'),
    'chave' => env('SMS_CHAVE'),
    'remetente' => env('SMS_REMETENTE', 'SIGA'),
    // Nomes dos campos do JSON, que mudam de fornecedor para fornecedor
    'campos' => [
        'destino' => env('SMS_CAMPO_DESTINO', 'to'),
        'remetente' => env('SMS_CAMPO_REMETENTE', 'from'),
        'texto' => env('SMS_CAMPO_TEXTO', 'message'),
    ],
];
