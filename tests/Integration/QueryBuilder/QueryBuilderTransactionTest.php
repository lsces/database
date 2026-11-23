<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use RuntimeException;

#[CoversNothing]
class QueryBuilderTransactionTest extends AbstractIntegrationTestCase
{
    use QueryBuilderTestHelpers;

    public function tearDown(): void
    {
        $connection = DB::connection();

        if ($connection->driver() === Driver::Firebird) {
            // Firebird cannot drop tables still referenced by prepared statements.
            $connection->setStatementCache(statement_cache: null);
        }

        parent::tearDown();
    }

    public function testFirebirdExecHonoursTransactionBoundaries(): void
    {
        $connection = DB::connection();

        if ($connection->driver() !== Driver::Firebird) {
            self::markTestSkipped('Requires Firebird');
        }

        $connection->exec('INSERT INTO "pfx_users" ("name", "email") VALUES (\'Before\', \'before@e.com\')');

        $connection->beginTransaction();
        $connection->exec('INSERT INTO "pfx_users" ("name", "email") VALUES (\'Rollback\', \'rollback@e.com\')');
        $connection->rollBack();

        self::assertTrue((bool) $connection->pdo()->getAttribute(PDO::ATTR_AUTOCOMMIT));
        self::assertSame(1, DB::query('users')->count());

        $connection->beginTransaction();
        $connection->exec('INSERT INTO "pfx_users" ("name", "email") VALUES (\'Commit\', \'commit@e.com\')');
        $connection->commit();

        self::assertTrue((bool) $connection->pdo()->getAttribute(PDO::ATTR_AUTOCOMMIT));
        self::assertSame(2, DB::query('users')->count());
    }

    public function testForUpdateGetWithinTransaction(): void
    {
        $this->seedUsers();

        DB::transaction(static function (): void {
            $rows = DB::query('users')->select('*')
                ->whereEqual(column: 'name', value: 'Alice')
                ->forUpdate()
                ->get();

            self::assertCount(1, $rows);
            self::assertSame('Alice', self::col($rows[0], 'name'));

            DB::query('users')->whereEqual(column: 'name', value: 'Alice')->update(['age' => 31]);
        });

        self::assertSame(31, DB::query('users')->whereEqual(column: 'name', value: 'Alice')
            ->orderBy(DB::ascending('id'))->value(column: 'age'));
    }

    public function testForUpdateFirstWithinTransaction(): void
    {
        $this->seedUsers();

        DB::transaction(static function (): void {
            $row = DB::query('users')->select('*')
                ->whereEqual(column: 'name', value: 'Alice')
                ->orderBy(DB::ascending('id'))
                ->forUpdate()
                ->first();

            self::assertNotNull($row);
            self::assertSame('Alice', self::col($row, 'name'));
        });
    }

    public function testTransactionCommits(): void
    {
        $result = DB::transaction(static function (): string {
            DB::query('users')->insert(['name' => 'TxUser', 'email' => 'tx@e.com', 'age' => 50]);

            return 'ok';
        });

        self::assertSame('ok', $result);
        self::assertSame(1, DB::query('users')->count());
    }

    public function testTransactionRollsBackOnException(): void
    {
        $exception = new RuntimeException('Rollback');

        try {
            DB::transaction(static function () use ($exception): void {
                DB::query('users')->insert(['name' => 'TxUser', 'email' => 'tx@e.com', 'age' => 50]);
                throw $exception;
            });
        } catch (RuntimeException $caught) {
            self::assertSame($exception, $caught);
        }

        self::assertSame(0, DB::query('users')->count());
    }

    public function testManualBeginCommit(): void
    {
        DB::connection()->beginTransaction();
        DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30]);
        DB::connection()->commit();

        self::assertSame(1, DB::query('users')->count());
    }

    public function testManualBeginRollback(): void
    {
        DB::connection()->beginTransaction();
        DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30]);
        DB::connection()->rollBack();

        self::assertSame(0, DB::query('users')->count());
    }

    public function testMigratePreservesExistingData(): void
    {
        $this->seedUsers();

        $target = $this->schema()->alterTable('users', static fn ($table) => $table->addColumn(
            DB::varchar(name: 'city', length: 100),
        ));

        $sql = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);

        foreach ($sql as $statement) {
            DB::connection()->exec($statement);
        }

        self::assertSame(3, DB::query('users')->count());

        $alice = DB::query('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertNotNull($alice);
        self::assertSame('alice@example.com', self::col($alice, 'email'));
    }
}
