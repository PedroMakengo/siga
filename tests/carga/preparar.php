<?php

declare(strict_types=1);

/**
 * Cria as contas do teste de carga e escreve as chaves das sessões para correr.mjs.
 * Só corre com APP_ENV=local ou staging, porque cria contas na base de dados.
 *
 *   php tests/carga/preparar.php chaves.json          cria 500 contas
 *   php tests/carga/preparar.php --limpar             apaga-as
 */

use App\Core\App;
use App\Core\Config;
use App\Core\Database;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$c = App::arrancar(dirname(__DIR__, 2));
if (!in_array($c->get(Config::class)->get('app.env'), ['local', 'staging'], true)) {
    fwrite(STDERR, "Isto cria contas de teste: só corre com APP_ENV=local ou staging.\n");
    exit(1);
}
$db = $c->get(Database::class);
$destino = $argv[1] ?? '--limpar';
$db->executar("DELETE s FROM sessoes s JOIN utentes u ON u.id = s.utente_id WHERE u.email LIKE 'carga-%@siga.invalid'");
$db->executar("DELETE FROM utentes WHERE email LIKE 'carga-%@siga.invalid'");
if ($destino === '--limpar') {
    exit("Contas de teste apagadas.\n");
}

$chaves = [];
$db->transaccao(function () use ($db, &$chaves): void {
    for ($i = 1; $i <= 500; $i++) {
        $utente = $db->inserir('utentes', ['nome_completo' => "Carga {$i}", 'tipo_documento_id' => 1, 'numero_documento' => "CARGA{$i}", 'data_nascimento' => '1990-01-01', 'email' => "carga-{$i}@siga.invalid",
            'telemovel' => "CARGA{$i}", 'senha_hash' => '!', 'aceitou_termos_em' => date('Y-m-d H:i:s'), 'email_verificado_em' => date('Y-m-d H:i:s')]);
        $chaves[] = $chave = bin2hex(random_bytes(32));
        $db->inserir('sessoes', ['utente_id' => $utente, 'token_hash' => hash('sha256', $chave), 'lembrar' => 1, 'expira_em' => date('Y-m-d H:i:s', time() + 86400)]);
    }
});
file_put_contents($destino, json_encode($chaves, JSON_THROW_ON_ERROR));
echo "500 contas criadas.\n";
