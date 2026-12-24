<?php

declare(strict_types=1);

/*
 * Um dos processos simultâneos de FilaHttpTest. Escreve uma linha por tentativa: a senha ou o código do erro.
 * Uso: php concorrencia_fila.php <instante de arranque> emitir <posto> <serviço> <vezes>
 *      php concorrencia_fila.php <instante de arranque> atender <funcionário> <vezes>
 */

use App\Core\App;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Fila\Services\SenhaService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;

require __DIR__ . '/bootstrap.php';

[, $arranque, $modo, $a, $b] = $argv;
$senhas = App::contentor()->get(SenhaService::class);
$balcao = App::contentor()->get(BalcaoService::class);
$global = Ambito::de(['ambito' => 'GLOBAL']);
usleep(max(0, (int) (((float) $arranque - microtime(true)) * 1_000_000)));

for ($i = 0; $i < (int) ($modo === 'emitir' ? $argv[5] : $b); $i++) {
    try {
        if ($modo === 'emitir') {
            echo $senhas->presencial(['posto_id' => $a, 'servico_id' => $b], $global)['numero'], "\n";
        } else {
            $balcao->chamarProxima((int) $a);
            $actual = $balcao->estado((int) $a)['actual'];
            echo $actual['numero'], "\n";
            $balcao->iniciar($actual['id'], (int) $a);
            $balcao->terminar($actual['id'], ['resultado' => 'CONCLUIDA'], (int) $a);
        }
    } catch (ErroDominio $erro) {
        echo "{$erro->codigo}\n";
    } catch (Throwable $erro) {
        echo get_class($erro) . ': ' . $erro->getMessage() . "\n";
    }
}
