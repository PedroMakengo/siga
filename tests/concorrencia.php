<?php

declare(strict_types=1);

/*
 * Um dos processos simultâneos de MarcacaoHttpTest.
 * Uso: php concorrencia.php <instante de arranque> <utente:vaga[:primeiro]> [<utente:vaga> ...]
 * Com ":primeiro", serve qualquer médico a essa hora. Reserva e confirma cada par e escreve uma linha por tentativa: OK ou o código do erro.
 */

use App\Core\App;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Exceptions\ErroDominio;

require __DIR__ . '/bootstrap.php';

$servico = App::contentor()->get(MarcacaoService::class);
usleep(max(0, (int) (((float) $argv[1] - microtime(true)) * 1_000_000)));

foreach (array_slice($argv, 2) as $n => $par) {
    [$utente, $vaga] = array_map(intval(...), explode(':', $par));
    $primeiro = str_ends_with($par, ':primeiro');
    try {
        $id = $servico->reservar($utente, $vaga, $primeiro);
        $servico->confirmar($utente, $id, null, sprintf('aaaaaaaa-0000-4000-9000-%012d', $id));
        echo "OK\n";
    } catch (ErroDominio $erro) {
        echo "{$erro->codigo}\n";
    } catch (Throwable $erro) {
        echo get_class($erro) . ': ' . $erro->getMessage() . "\n";
    }
}
