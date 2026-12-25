<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;

/** Recria a base de testes quando é preciso e desfaz as alterações de cada teste. */
abstract class CasoComBase extends TestCase
{
    /** Quem gravar mesmo na base põe isto a false, para o teste seguinte não herdar os dados. */
    protected static bool $pronta = false;

    protected Database $db;

    protected function setUp(): void
    {
        // Uma aplicação nova: os serviços guardam estado, que passaria de um teste para o outro.
        App::arrancar(dirname(__DIR__, 2));
        if (!self::$pronta) {
            self::recriar();
            self::$pronta = true;
        }
        $this->db = App::contentor()->get(Database::class);
        $this->db->pdo()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->db->pdo()->inTransaction()) {
            $this->db->pdo()->rollBack();
        }
    }

    private static function recriar(): void
    {
        $c = App::contentor()->get(Config::class)->get('database');
        self::assertStringEndsWith('_teste', $c['nome'], 'Esta não é a base de testes: não a vou apagar.');
        $pdo = new PDO("mysql:host={$c['host']};port={$c['porta']};charset=utf8mb4", $c['utilizador'], $c['senha']);
        $pdo->exec("DROP DATABASE IF EXISTS `{$c['nome']}`");
        $pdo->exec("CREATE DATABASE `{$c['nome']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        App::contentor()->get(Migrator::class)->migrar();
        $db = App::contentor()->get(Database::class);
        foreach (['base', 'demo'] as $seed) {
            $db->transaccao(require dirname(__DIR__, 2) . "/database/seeds/{$seed}.php");
        }
    }
}
