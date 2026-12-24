<?php

declare(strict_types=1);

return [
    'host' => env('DB_HOST', '127.0.0.1'),
    'porta' => (int) env('DB_PORTA', '3306'),
    'nome' => env('DB_NOME', 'siga'),
    'utilizador' => env('DB_UTILIZADOR', 'root'),
    'senha' => env('DB_SENHA', ''),
    // Reutiliza a ligação entre pedidos. O MySQL tem de aceitar tantas ligações quantos os processos do PHP (max_connections).
    'persistente' => env('DB_PERSISTENTE', 'false') === 'true',
];
