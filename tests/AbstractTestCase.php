<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase;

use Fisharebest\Database\Connection;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use PDO;
use Pdo\Firebird;
use Pdo\Mysql;
use Pdo\Pgsql;
use Pdo\Sqlite;
use PHPUnit\Framework\TestCase;

use function preg_quote;
use function strtok;

use const PHP_VERSION_ID;

abstract class AbstractTestCase extends TestCase
{
    public function setUp(): void
    {
        $pdo = $this->pdo();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        DB::attach(pdo: $pdo, prefix: 'pfx_');

        $this->applySchema($this->schema());
        $this->populateDatabase();
    }

    public function tearDown(): void
    {
        $this->applySchema(new Schema());

        DB::disconnect();
    }

    protected function schema(): Schema
    {
        return new Schema([]);
    }

    protected function populateDatabase(): void
    {
    }

    /**
     * Unit tests use an in-memory SQLite database
     */
    protected function pdo(): PDO
    {
        return $this->createPdo('sqlite::memory:', '', '');
    }

    /**
     * Integration tests use a real database
     */
    protected function createPdo(string $dsn, string $username, string $password): PDO
    {
        $driver = strtok($dsn, ':');

        if (PHP_VERSION_ID < 80400) {
            return new PDO($dsn, $username, $password);
        }

        return match ($driver) {
            'sqlite'   => new Sqlite($dsn, $username, $password),
            'mysql'    => new Mysql($dsn, $username, $password),
            'pgsql'    => new Pgsql($dsn, $username, $password),
            'firebird' => new Firebird($dsn, $username, $password),
            default    => new PDO($dsn, $username, $password),
        };
    }

    protected function applySchema(Schema $target): void
    {
        $mode = new MigrationMode(strict_not_null: false, drop_orphan_columns: true, drop_orphan_tables: true);
        DB::migrate($target, mode: $mode, execute: true);
    }

    /**
     * Polyfill for PHPUNIT 12 / PHP 8.3
     */
    protected function expectExceptionMessageExact(string $message): void
    {
        $this->expectExceptionMessageMatches('/^' . preg_quote($message, '/') . '$/');
    }
}
