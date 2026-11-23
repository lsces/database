<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Connection;
use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Schema\MigrationMode;
use PDO;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use const PHP_VERSION_ID;

#[CoversClass(DB::class)]
#[CoversClass(Connection::class)]
class NamedConnectionsTest extends TestCase
{
    protected function setUp(): void
    {
        DB::attach(pdo: $this->sqlite(), prefix: 'first_');
        DB::attach(pdo: $this->sqlite(), prefix: 'second_', name: 'second');
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        DB::disconnect(name: 'second');
    }

    public function testNamedQueriesAndSchemaOperationsAreIsolated(): void
    {
        $second = DB::connection(name: 'second');
        $schema = DB::schema(tables: [
            DB::table(name: 'items', columns: [DB::varchar(name: 'name', length: 30)]),
        ]);
        $mode = new MigrationMode(strict_not_null: false);

        self::assertNotEmpty(iterator_to_array($second->migrate(target: $schema, mode: $mode, execute: false)));
        self::assertFalse($second->hasTable(table: 'items'));
        $second->migrate(target: $schema, mode: $mode, execute: true);

        self::assertFalse(DB::hasTable(table: 'items'));
        self::assertTrue($second->hasTable(table: 'items'));
        self::assertTrue($second->hasColumn(table: 'items', column: 'name'));
        self::assertSame('items', $second->introspect()->getTable('items')->getName());
        self::assertSame('"second_items"', $second->wrapTable(table: 'items'));
        self::assertSame('"second_items"."name"', $second->wrapColumn(column: 'items.name'));
        self::assertSame('"first_items"', DB::wrapTable(table: 'items'));
        self::assertSame('SELECT * FROM "second_items"', $second->query()->from('items')->select('*')->toSql());

        $second->query(table: 'items')->insert(['name' => 'named']);
        self::assertSame('named', $second->query(table: 'items')->value('name'));

        $expression = $second->caseWhen(
            condition: static fn (QueryBuilder $query): QueryBuilder => $query->whereEqual('name', 'named'),
            result: 'matched',
        )->otherwise('unmatched');
        self::assertSame('matched', $second->query(table: 'items')->select($expression)->value($expression));
        self::assertCount(1, $second->now()->getBindings());

        $second->dropTableIfExists(table: 'items');
        self::assertFalse($second->hasTable(table: 'items'));
    }

    public function testNamedTransactionsUseTheSelectedConnection(): void
    {
        $second = DB::connection(name: 'second');
        $second->exec('CREATE TABLE second_items (name TEXT)');

        try {
            $second->transaction(callback: static function () use ($second): void {
                $second->query(table: 'items')->insert(['name' => 'rolled back']);
                if ($second->query(table: 'items')->count() === 1) {
                    throw new RuntimeException('rollback');
                }
            });
            self::fail('The transaction should propagate the exception');
        } catch (RuntimeException $exception) {
            self::assertSame('rollback', $exception->getMessage());
        }

        self::assertSame(0, $second->query(table: 'items')->count());
        self::assertFalse(DB::connection()->pdo()->inTransaction());

        $called = false;
        $second->transactionDDL(callback: static function () use (&$called): void {
            $called = true;
        });
        self::assertTrue($called);
        $called = false;
        $second->identityInsert(table: 'items', callback: static function () use (&$called): void {
            $called = true;
        });
        self::assertTrue($called);
    }

    public function testReplacingAndDisconnectingConnectionsAreIndependent(): void
    {
        $default = DB::connection();
        $old = DB::connection(name: 'second');
        $old_query = $old->query(table: 'items');

        DB::attach(pdo: $this->sqlite(), prefix: 'replacement_', name: 'second');
        self::assertSame($default, DB::connection());
        self::assertNotSame($old, DB::connection(name: 'second'));
        self::assertSame('SELECT * FROM "second_items"', $old_query->select('*')->toSql());
        self::assertSame('"replacement_items"', DB::connection(name: 'second')->wrapTable(table: 'items'));

        DB::disconnect(name: 'second');
        self::assertSame($default, DB::connection());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Connection "second" is not attached');
        DB::connection(name: 'second');
    }

    public function testFailedAttachmentPreservesConnections(): void
    {
        $default = DB::connection();
        $second = DB::connection(name: 'second');

        try {
            DB::attach(pdo: new PDO('sqlite::memory:'), name: 'second');
            self::fail('Attaching a SQLite connection without foreign keys should fail');
        } catch (DatabaseException $exception) {
            self::assertSame(
                'SQLite connections must enable foreign key enforcement before attaching',
                $exception->getMessage(),
            );
        }

        self::assertSame($default, DB::connection());
        self::assertSame($second, DB::connection(name: 'second'));
    }

    public function testDisconnectingDefaultDoesNotDisconnectNamedConnection(): void
    {
        $second = DB::connection(name: 'second');
        DB::disconnect();

        self::assertSame($second, DB::connection(name: 'second'));
        self::assertSame('"second_items"', $second->wrapTable(table: 'items'));
        $second->exec('CREATE TABLE second_items (name TEXT)');
        $second->query(table: 'items')->insert(['name' => 'independent']);
        self::assertSame('independent', $second->query(table: 'items')->value('name'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Connection "default" is not attached');
        DB::connection();
    }

    private function sqlite(): PDO
    {
        $pdo = PHP_VERSION_ID < 80400 ? new PDO('sqlite::memory:') : new Sqlite('sqlite::memory:');
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }
}
