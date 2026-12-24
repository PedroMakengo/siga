<?php

declare(strict_types=1);

return [
    // log (só em local) | smtp
    'driver' => env('MAIL_DRIVER', 'log'),
    'host' => env('MAIL_HOST'),
    'porta' => (int) env('MAIL_PORTA', '587'),
    'utilizador' => env('MAIL_UTILIZADOR'),
    'senha' => env('MAIL_SENHA'),
    // tls | ssl | vazio
    'seguranca' => env('MAIL_SEGURANCA', 'tls'),
    'remetente' => env('MAIL_REMETENTE', 'nao-responder@siga.test'),
];
