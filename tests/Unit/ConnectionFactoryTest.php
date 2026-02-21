<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Connection;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\TestDatabase\AbstractTestCase;
use PDO;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

use function class_exists;

#[CoversClass(Connection::class)]
class ConnectionFactoryTest extends AbstractTestCase
{
    public function testFromPdo(): void
    {
        $connection = new Connection($this->pdo(), 'pfx_');

        self::assertSame(Driver::SQLite, $connection->driver());
        self::assertSame('pfx_', $connection->prefix());
    }

    public function testDetectsDriver(): void
    {
        $connection = new Connection($this->pdo());

        self::assertInstanceOf(SqliteGrammar::class, $connection->grammar());
        self::assertSame(Driver::SQLite, $connection->driver());
    }

    public function testDefaultsToEmptyPrefix(): void
    {
        $connection = new Connection($this->pdo());

        self::assertSame('', $connection->prefix());
    }
}
