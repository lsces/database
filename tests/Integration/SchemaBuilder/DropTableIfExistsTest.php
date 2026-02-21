<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\StatementLoggerInterface;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DB::class)]
class DropTableIfExistsTest extends AbstractIntegrationTestCase
{
    #[Override]
    protected function schema(): Schema
    {
        return new Schema();
    }

    #[Override]
    protected function populateDatabase(): void
    {
    }

    public function testDropTableIfExists(): void
    {
        $connection = DB::connection();
        $table      = $connection->grammar()->quoteIdentifier($connection->prefix() . 'drop_target');
        $connection->exec('CREATE TABLE ' . $table . ' (id INTEGER)');
        self::assertTrue(DB::hasTable(table: 'drop_target'));

        $logger = new class implements StatementLoggerInterface {
            /** @var list<string> */
            public array $statements = [];

            public function log(string $sql, array $bindings, float $duration, QueryException|null $error): void
            {
                $this->statements[] = $sql;
            }
        };
        $connection->setStatementLogger($logger);

        try {
            DB::dropTableIfExists(table: 'drop_target');
            DB::dropTableIfExists(table: 'drop_target');
        } finally {
            $connection->setStatementLogger(null);
        }

        self::assertFalse(DB::hasTable(table: 'drop_target'));

        if ($connection->driver() === Driver::Firebird) {
            self::assertSame([
                $connection->adaptor()::TABLES_SQL,
                'DROP TABLE ' . $table,
                $connection->adaptor()::TABLES_SQL,
            ], $logger->statements);
        } else {
            self::assertSame([
                'DROP TABLE IF EXISTS ' . $table,
                'DROP TABLE IF EXISTS ' . $table,
            ], $logger->statements);
        }
    }
}
