<?php

declare(strict_types=1);

// SMTP a fingir: aceita uma mensagem, guarda-a em $argv[2] e acaba. Uso: php smtp.php <porta> <ficheiro>
$servidor = stream_socket_server("tcp://127.0.0.1:{$argv[1]}");
$c = stream_socket_accept($servidor, 15) ?: exit(1);
fwrite($c, "220 teste\r\n");
$mensagem = '';
$dados = false;
while (($linha = fgets($c)) !== false) {
    if ($dados) {
        if ($linha === ".\r\n") {
            $dados = false;
            file_put_contents($argv[2], $mensagem);
            fwrite($c, "250 ok\r\n");
        } else {
            $mensagem .= $linha;
        }
        continue;
    }
    $dados = str_starts_with($linha, 'DATA');
    fwrite($c, match (substr($linha, 0, 4)) {
        'DATA' => "354 envie\r\n",
        'QUIT' => "221 adeus\r\n",
        default => "250 ok\r\n",
    });
}
