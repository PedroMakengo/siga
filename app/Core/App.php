<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use RuntimeException;

/** Arranque comum ao site (public/index.php), à consola (bin/console) e aos testes. */
final class App
{
    private static ?Container $contentor = null;

    public static function arrancar(string $raiz): Container
    {
        // Antes de tudo: um erro a ler a configuração mostrava caminhos e valores no ecrã.
        ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
        Dotenv::createImmutable($raiz)->safeLoad();
        $config = Config::carregar("{$raiz}/config");

        date_default_timezone_set((string) $config->get('app.fuso'));
        mb_internal_encoding('UTF-8');
        error_reporting(E_ALL);

        $c = new Container();
        $c->instancia(Config::class, $config);
        $c->instancia(View::class, new View("{$raiz}/app/Views"));
        $c->instancia(Tradutor::class, new Tradutor(require "{$raiz}/lang/pt.php", "{$raiz}/lang/tipos"));
        $c->fabrica(LoggerInterface::class, static function () use ($raiz, $config): Logger {
            $ficheiro = new RotatingFileHandler("{$raiz}/storage/logs/siga.log", 30, $config->local() ? Level::Debug : Level::Info);
            $ficheiro->setFormatter(new JsonFormatter());

            return new Logger('siga', [$ficheiro]);
        });
        $c->fabrica(Router::class, static function () use ($raiz, $config): Router {
            $router = new Router();
            (require "{$raiz}/config/rotas.php")($router, $config);

            return $router;
        });
        $c->fabrica(Migrator::class, static fn (Container $c): Migrator
            => new Migrator($c->get(Database::class), "{$raiz}/database/migrations"));

        return self::$contentor = $c;
    }

    /** Só para os helpers das views. As classes recebem as dependências no construtor. */
    public static function contentor(): Container
    {
        return self::$contentor ?? throw new RuntimeException('A aplicação ainda não arrancou.');
    }
}
