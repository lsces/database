<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use Fisharebest\Database\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversNothing]
class QueryEdgeCaseTest extends AbstractTestCase
{
    protected function schema(): Schema
    {
        return DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 255)->notNull(),
                    DB::varchar(name: 'email', length: 255),
                    DB::integer(name: 'age'),
                    DB::integer(name: 'active')->default(1),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'orders',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id'),
                    DB::float(name: 'total'),
                    DB::varchar(name: 'status', length: 255),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'keywords',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'order'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);
    }

    private static function col(object $row, string $column): int|float|string|null
    {
        $values = (array) $row;
        $value = $values[$column] ?? null;

        if ($value === null || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return '';
    }

    private function seedUsers(): void
    {
        DB::query()
            ->from('users')
            ->insert(['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30, 'active' => 1]);

        DB::query()
            ->from('users')
            ->insert(['name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25, 'active' => 1]);

        DB::query()
            ->from('users')
            ->insert(['name' => 'Charlie', 'email' => null, 'age' => 40, 'active' => 0]);
    }

    public function testFromPrefixesTablesInSql(): void
    {
        $sql = DB::query()->from('users')->select('*')->toSql();

        self::assertStringContainsString('FROM "pfx_users"', $sql);
    }

    public function testJoinPrefixesTablesInSql(): void
    {
        $sql = DB::query()->from('users')->select('*')
            ->join('orders', ['orders.user_id' => 'users.id'])
            ->toSql();

        self::assertStringContainsString('JOIN "pfx_orders"', $sql);
    }

    public function testJoinSupportsValueConditions(): void
    {
        $query = DB::query()->from('users')->select('*')
            ->join('orders', ['orders.status' => new Value('paid')]);

        self::assertStringContainsString('JOIN "pfx_orders"', $query->toSql());
        self::assertSame(['paid'], $query->getBindings());
    }

    public function testReservedWordColumnsAreQuoted(): void
    {
        $sql = DB::query()->from('keywords')->select('*')->whereEqual('order', 1)->toSql();

        self::assertStringContainsString('WHERE "order" = ?', $sql);
    }

    public function testFromSupportsTableAliases(): void
    {
        $sql = DB::query()
            ->select('*')
            ->from('users', 'u')
            ->toSql();

        self::assertStringContainsString('FROM "pfx_users" AS "u"', $sql);
    }

    public function testSelectWrapsColumnAliases(): void
    {
        $sql = DB::query()->from('users')->select('name AS user_name')->toSql();

        self::assertStringContainsString('SELECT "name" AS "user_name"', $sql);
    }

    public function testGetReturnsEmptyArrayOnEmptyTable(): void
    {
        self::assertSame([], DB::query()->from('users')->select('*')->get());
    }

    public function testFirstReturnsNullOnEmptyTable(): void
    {
        self::assertNull(DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->first());
    }

    public function testCountReturnsZeroOnEmptyTable(): void
    {
        self::assertSame(0, DB::query()->from('users')->count());
    }

    public function testPluckReturnsEmptyArrayOnEmptyTable(): void
    {
        self::assertSame([], DB::query()->from('users')->pluck('name'));
    }

    public function testExistsReturnsFalseOnEmptyTable(): void
    {
        self::assertFalse(DB::query()->from('users')->select('*')->exists());
    }

    public function testDoesntExistReturnsTrueOnEmptyTable(): void
    {
        self::assertTrue(DB::query()->from('users')->select('*')->doesntExist());
    }

    public function testExpressionSelectReturnsExpectedValue(): void
    {
        $row = DB::query()
            ->select(new RawExpression('1 AS "one"'))
            ->orderBy(DB::ascending(new RawExpression('1')))
            ->first();

        self::assertNotNull($row);
        self::assertSame(1, self::col($row, 'one'));
    }

    public function testExpressionWhereFiltersCorrectly(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereGreaterThan(new RawExpression('"age" + 1'), 30)
            ->orderBy(DB::ascending('id'))
            ->get();

        self::assertSame(['Alice', 'Charlie'], array_map(
            static fn (object $row): int|float|string|null => self::col($row, 'name'),
            $results,
        ));
    }

    public function testExpressionOrderByCanBeExecuted(): void
    {
        $this->seedUsers();

        try {
            $results = DB::query()->from('users')->select('*')
                ->orderBy(DB::ascending(new RawExpression('"name" || "email"')))
                ->get();
        } catch (QueryException $exception) {
            self::fail($exception->getMessage());
        }

        self::assertCount(3, $results);
    }

    public function testBuilderCanBeReusedAcrossGetCalls(): void
    {
        $this->seedUsers();

        $query = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'));

        $first = array_map(
            static fn (object $row): int|float|string|null => self::col($row, 'name'),
            $query->get(),
        );
        $second = array_map(
            static fn (object $row): int|float|string|null => self::col($row, 'name'),
            $query->get(),
        );

        self::assertSame($first, $second);
    }

    public function testInsertStoresNullValues(): void
    {
        DB::query()->from('users')->insert(['name' => 'Dana', 'email' => null, 'age' => null, 'active' => 1]);

        $row = DB::query()->from('users')->select('*')->whereEqual('name', 'Dana')
            ->orderBy(DB::ascending('id'))->first();

        self::assertNotNull($row);
        self::assertNull(self::col($row, 'email'));
        self::assertNull(self::col($row, 'age'));
    }

    public function testUpdateCanSetColumnsToNull(): void
    {
        DB::query()
            ->from('users')
            ->insert(['name' => 'Eve', 'email' => 'eve@example.com', 'age' => 28, 'active' => 1]);

        DB::query()
            ->from('users')
            ->whereEqual('name', 'Eve')
            ->update(['email' => null]);

        $row = DB::query()
            ->from('users')
            ->select('*')
            ->whereEqual('name', 'Eve')
            ->orderBy(DB::ascending('id'))->first();

        self::assertNotNull($row);
        self::assertNull(self::col($row, 'email'));
    }

    public function testWhereNestedSupportsOrBoolean(): void
    {
        $sql = DB::query()->from('users')->select('*')
            ->whereEqual('active', 1)
            ->orWhereNested(static function (QueryBuilder $query): QueryBuilder {
                return $query->whereEqual('a', 1)->orWhereEqual('b', 2);
            })
            ->toSql();

        self::assertSame('SELECT * FROM "pfx_users" WHERE "active" = ? OR ("a" = ? OR "b" = ?)', $sql);
    }
}
