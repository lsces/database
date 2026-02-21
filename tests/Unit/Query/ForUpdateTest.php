<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\Grammar\AbstractMySqlGrammar;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AbstractMySqlGrammar::class)]
#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(FirebirdGrammar::class)]
#[CoversClass(MariaDbGrammar::class)]
#[CoversClass(MySqlGrammar::class)]
#[CoversClass(PostgreSqlGrammar::class)]
#[CoversClass(QueryBuilder::class)]
#[CoversClass(SqliteGrammar::class)]
#[CoversClass(SqlServerGrammar::class)]
class ForUpdateTest extends TestCase
{
    /**
     * @return array<string, array{GrammarInterface, string, list<int>}>
     */
    public static function lockingSelects(): array
    {
        return [
            'mysql' => [
                new MySqlGrammar('pfx_'),
                'SELECT * FROM `pfx_users` AS `u` WHERE `u`.`id` > ? ORDER BY `u`.`id` ASC LIMIT ? OFFSET ? FOR UPDATE',
                [3, 2, 1],
            ],
            'mariadb' => [
                new MariaDbGrammar('pfx_'),
                'SELECT * FROM `pfx_users` AS `u` WHERE `u`.`id` > ? ORDER BY `u`.`id` ASC LIMIT ? OFFSET ? FOR UPDATE',
                [3, 2, 1],
            ],
            'postgresql' => [
                new PostgreSqlGrammar('pfx_'),
                'SELECT * FROM "pfx_users" AS "u" WHERE "u"."id" > ? ORDER BY "u"."id" ASC LIMIT ? OFFSET ? FOR UPDATE',
                [3, 2, 1],
            ],
            'sqlserver' => [
                new SqlServerGrammar('pfx_'),
                'SELECT * FROM [pfx_users] AS [u] WITH (UPDLOCK, ROWLOCK)'
                    . ' WHERE [u].[id] > ? ORDER BY [u].[id] ASC OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
                [3, 1, 2],
            ],
            'firebird' => [
                new FirebirdGrammar('pfx_'),
                'SELECT * FROM "pfx_users" AS "u" WHERE "u"."id" > ? ORDER BY "u"."id" ASC ROWS ? TO ? WITH LOCK',
                [3, 2, 3],
            ],
            'sqlite' => [
                new SqliteGrammar('pfx_'),
                'SELECT * FROM "pfx_users" AS "u" WHERE "u"."id" > ? ORDER BY "u"."id" ASC LIMIT ? OFFSET ?',
                [3, 2, 1],
            ],
        ];
    }

    /**
     * @param list<int> $bindings
     */
    #[DataProvider('lockingSelects')]
    public function testForUpdateCompilesDialect(GrammarInterface $grammar, string $sql, array $bindings): void
    {
        $query = (new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $grammar,
        ))->forUpdate()
            ->from(table: 'users', alias: 'u')
            ->select('*')
            ->whereGreaterThan(column: 'u.id', value: 3)
            ->orderBy(DB::ascending('u.id'))
            ->limit(limit: 2)
            ->offset(offset: 1);

        self::assertTrue($query->isForUpdate());
        self::assertSame($sql, $query->toSql());
        self::assertSame($bindings, $query->getBindings());
    }

    public function testForUpdateIsImmutable(): void
    {
        $query = (new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new MySqlGrammar(),
        ))->from(table: 'users')->select('*');

        $locked = $query->forUpdate();

        self::assertNotSame($query, $locked);
        self::assertFalse($query->isForUpdate());
        self::assertTrue($locked->isForUpdate());
        self::assertSame('SELECT * FROM `users`', $query->toSql());
        self::assertSame('SELECT * FROM `users` FOR UPDATE', $locked->toSql());
        self::assertSame($locked->toSql(), $locked->forUpdate()->toSql());
    }

    public function testSqliteForUpdateIsNoOp(): void
    {
        $query = (new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new SqliteGrammar(),
        ))->from(table: 'users')->select('*')->whereEqual(column: 'id', value: 1);

        self::assertSame($query->toSql(), $query->forUpdate()->toSql());
        self::assertSame($query->getBindings(), $query->forUpdate()->getBindings());
    }

    public function testSqlServerLocksJoinedTables(): void
    {
        $query = (new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new SqlServerGrammar('pfx_'),
        ))->from(table: 'users', alias: 'u')->select('u.id')
            ->join(table: 'orders AS o', conditions: ['o.user_id' => 'u.id'])
            ->leftJoin(table: 'settings AS s', conditions: ['s.id' => 'u.id'])
            ->crossJoin(table: 'categories')
            ->forUpdate();

        self::assertSame(
            'SELECT [u].[id] FROM [pfx_users] AS [u] WITH (UPDLOCK, ROWLOCK)'
                . ' INNER JOIN [pfx_orders] AS [o] WITH (UPDLOCK, ROWLOCK) ON [o].[user_id] = [u].[id]'
                . ' LEFT JOIN [pfx_settings] AS [s] WITH (UPDLOCK, ROWLOCK) ON [s].[id] = [u].[id]'
                . ' CROSS JOIN [pfx_categories] WITH (UPDLOCK, ROWLOCK)',
            $query->toSql(),
        );
        self::assertSame([], $query->getBindings());
    }

    public function testSqlServerRejectsLockOnDerivedTable(): void
    {
        $query = (new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new SqlServerGrammar(),
        ))->from(table: 'users')->select('*');

        $this->expectException(UnsupportedFeatureException::class);
        $this->expectExceptionMessage('forUpdate() on a derived table is not supported on sqlsrv');

        $sql = $query->fromSub(query: $query, alias: 'u')->forUpdate()->toSql();
    }

    public function testSqlServerCanLockInsideDerivedTable(): void
    {
        $query = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new SqlServerGrammar(),
        );
        $inner = $query->from(table: 'users')->select('*')->forUpdate();

        self::assertSame(
            'SELECT * FROM (SELECT * FROM [users] WITH (UPDLOCK, ROWLOCK)) AS [u]',
            $query->fromSub(query: $inner, alias: 'u')->select('*')->toSql(),
        );
    }

    public function testLockDoesNotLeakIntoSubquery(): void
    {
        $query = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: new PostgreSqlGrammar(),
        );
        $inner = $query->from(table: 'orders')->select('user_id')->whereEqual(column: 'status', value: 'pending');

        $locked = $query->from(table: 'users')->select('*')
            ->whereInSubquery(column: 'id', query: $inner)
            ->forUpdate();

        self::assertSame(
            'SELECT * FROM "users" WHERE "id" IN (SELECT "user_id" FROM "orders" WHERE "status" = ?) FOR UPDATE',
            $locked->toSql(),
        );
        self::assertSame(['pending'], $locked->getBindings());
    }
}
