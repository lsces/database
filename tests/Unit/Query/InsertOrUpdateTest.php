<?php

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(QueryBuilder::class)]
class InsertOrUpdateTest extends TestCase
{
    /**
     * @return iterable<string, array{Driver}>
     */
    public static function drivers(): iterable
    {
        foreach (Driver::cases() as $driver) {
            yield $driver->value => [$driver];
        }
    }

    private function grammar(Driver $driver): GrammarInterface
    {
        return match ($driver) {
            Driver::MySQL => new MySqlGrammar('p_'),
            Driver::MariaDB => new MariaDbGrammar('p_'),
            Driver::PostgreSQL => new PostgreSqlGrammar('p_'),
            Driver::SQLite => new SqliteGrammar('p_'),
            Driver::SqlServer => new SqlServerGrammar('p_'),
            Driver::Firebird => new FirebirdGrammar('p_'),
        };
    }

    /**
     * @return iterable<string, array{array<mixed>, array<mixed>, array<mixed>|null}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty keys' => [[], ['hits' => 1], null];
        yield 'empty insert' => [['id' => 1], [], ['hits' => 1]];
        yield 'empty update' => [['id' => 1], ['hits' => 1], []];
        yield 'null key' => [['id' => null], ['hits' => 1], null];
        yield 'key in insert' => [['id' => 1], ['id' => 1, 'hits' => 1], null];
        yield 'key in update' => [['id' => 1], ['hits' => 1], ['id' => 2]];
        yield 'key in differently cased update' => [['id' => 1], ['hits' => 1], ['ID' => 2]];
        yield 'duplicate columns ignoring case' => [['id' => 1], ['hits' => 1, 'HITS' => 2], null];
        yield 'numeric key column' => [[1], ['hits' => 1], null];
        yield 'numeric insert column' => [['id' => 1], [1], null];
        yield 'numeric update column' => [['id' => 1], ['hits' => 1], [1]];
        yield 'blank column' => [['id' => 1], [' ' => 1], null];
        yield 'qualified column' => [['counters.id' => 1], ['hits' => 1], null];
        yield 'aliased column' => [['id' => 1], ['hits AS count' => 1], null];
        yield 'wildcard' => [['id' => 1], ['*' => 1], null];
    }

    #[DataProvider('drivers')]
    public function testCompilesIndependentValuesAndExpressions(Driver $driver): void
    {
        $grammar = $this->grammar($driver);
        $connection = $this->createStub(ConnectionInterface::class);
        $query = new QueryBuilder($connection, $grammar, from: 'counters');
        $compiled = $grammar->compileInsertOrUpdate(
            $query,
            ['site' => 'home', 'page' => 'about'],
            ['hits' => 10, 'label' => 'initial'],
            ['hits' => new FunctionExpression('%s + %s', ['hits', DB::value(2)]), 'label' => 'updated'],
        );
        $column = $grammar->wrapColumn('counters.hits');

        self::assertStringContainsString($grammar->wrapColumn('hits') . ' = ' . $column . ' + ?', $compiled->sql);
        self::assertStringContainsString($grammar->wrapTable('counters'), $compiled->sql);
        self::assertSame(substr_count($compiled->sql, '?'), count($compiled->bindings));

        if ($driver === Driver::Firebird || $driver === Driver::SqlServer) {
            self::assertSame(['home', 'about', 2, 'updated', 'home', 'about', 10, 'initial'], $compiled->bindings);
            self::assertStringContainsString(
                $grammar->wrapColumn('counters.site') . ' = ? AND ' . $grammar->wrapColumn('counters.page') . ' = ?',
                $compiled->sql,
            );
        } else {
            self::assertSame(['home', 'about', 10, 'initial', 2, 'updated'], $compiled->bindings);
        }

        if ($driver === Driver::SqlServer) {
            self::assertStringContainsString('WITH (HOLDLOCK)', $compiled->sql);
            self::assertStringEndsWith(';', $compiled->sql);
        }
    }

    #[DataProvider('drivers')]
    public function testCompilesInsertExpressionsInSqlOrder(Driver $driver): void
    {
        $grammar = $this->grammar($driver);
        $query = new QueryBuilder($this->createStub(ConnectionInterface::class), $grammar, from: 'counters');
        $compiled = $grammar->compileInsertOrUpdate(
            $query,
            ['site' => 'home'],
            [
                'hits' => DB::raw('COALESCE(?, ?)', [2, 3]),
                'label' => DB::raw("'fixed'"),
            ],
            ['hits' => DB::value(4)],
        );

        self::assertStringContainsString('VALUES (?, COALESCE(?, ?), ' . "'fixed'" . ')', $compiled->sql);
        if ($driver === Driver::Firebird || $driver === Driver::SqlServer) {
            self::assertSame(['home', 4, 'home', 2, 3], $compiled->bindings);
        } else {
            self::assertSame(['home', 2, 3, 4], $compiled->bindings);
        }
    }

    #[DataProvider('drivers')]
    public function testDefaultsUpdateToInsertExpression(Driver $driver): void
    {
        $grammar = $this->grammar($driver);
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('update')->with(
            self::stringContains($grammar->wrapColumn('label') . ' = UPPER(?)'),
            $driver === Driver::Firebird || $driver === Driver::SqlServer
                ? ['home', 'initial', 'home', 'initial']
                : ['home', 'initial', 'initial'],
        )->willReturn(1);
        $query = new QueryBuilder($connection, $grammar, from: 'counters');

        self::assertSame(1, $query->insertOrUpdate(['site' => 'home'], ['label' => DB::raw('UPPER(?)', ['initial'])]));
    }

    public function testDefaultsUpdateValuesAndExecutesOneStatement(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('update')->with(
            'INSERT INTO "p_counters" ("id", "hits") VALUES (?, ?) ON CONFLICT ("id") DO UPDATE SET "hits" = ?',
            [1, 10, 10],
        )->willReturn(1);
        $query = new QueryBuilder($connection, new SqliteGrammar('p_'), from: 'counters');

        self::assertSame(1, $query->insertOrUpdate(['id' => 1], ['hits' => 10]));
    }

    public function testRejectsFilteredQuery(): void
    {
        $query = new QueryBuilder($this->createStub(ConnectionInterface::class), new SqliteGrammar(), from: 'counters');
        $query = $query->whereEqual('id', 2);

        $this->expectException(InvalidArgumentException::class);
        $query->insertOrUpdate(['id' => 1], ['hits' => 1]);
    }

    /**
     * @param array<mixed> $keys
     * @param array<mixed> $inserts
     * @param array<mixed>|null $updates
     */
    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValuesBeforeExecution(array $keys, array $inserts, array|null $updates): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->never())->method('update');
        $query = new QueryBuilder($connection, new SqliteGrammar(), from: 'counters');

        $this->expectException(InvalidArgumentException::class);
        (new ReflectionMethod($query, 'insertOrUpdate'))->invoke($query, $keys, $inserts, $updates);
    }

    public function testUsesExplicitNullAsDefaultUpdateValues(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('update')->with(
            self::isString(),
            [1, 10, 10],
        )->willReturn(1);
        $query = new QueryBuilder($connection, new SqliteGrammar(), from: 'counters');

        self::assertSame(1, $query->insertOrUpdate(['id' => 1], ['hits' => 10], update_values: null));
    }
}
