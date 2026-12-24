<?php

declare(strict_types=1);

use App\Core\App;
use Dotenv\Dotenv;

$raiz = dirname(__DIR__);
require "{$raiz}/vendor/autoload.php";

Dotenv::createImmutable($raiz)->safeLoad();

// Os testes apagam a base inteira: nunca podem usar a de desenvolvimento.
$base = env('DB_TESTE_NOME', 'siga_teste');
if (!str_ends_with($base, '_teste')) {
    fwrite(STDERR, "DB_TESTE_NOME tem de acabar em _teste (está \"{$base}\").\n");
    exit(1);
}
putenv("DB_NOME={$base}");
putenv('APP_ENV=testing');
putenv('APP_DEBUG=false');
putenv('APP_URL=http://localhost/siga');
putenv('APP_CHAVE=chave-dos-testes');
// Nunca enviar mensagens a sério, mesmo que o .env tenha o envio ligado.
foreach (['MAIL_DRIVER' => 'log', 'MAIL_HOST' => '127.0.0.1', 'MAIL_UTILIZADOR' => '', 'MAIL_SENHA' => '', 'SMS_DRIVER' => 'log', 'SMS_CHAVE' => ''] as $nome => $valor) {
    putenv("{$nome}={$valor}");
    $_ENV[$nome] = $_SERVER[$nome] = $valor;
}

App::arrancar($raiz);
