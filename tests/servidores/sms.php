<?php

declare(strict_types=1);

// Fornecedor de SMS a fingir, para `php -S`: devolve erro para o número 000 e guarda os outros pedidos.
$corpo = (string) file_get_contents('php://input');
if (str_contains($corpo, '"000"')) {
    http_response_code(402);
    echo 'sem saldo';
} else {
    file_put_contents((string) getenv('SMS_FICHEIRO'), json_encode(['chave' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'corpo' => json_decode($corpo, true)]));
    echo '{}';
}
