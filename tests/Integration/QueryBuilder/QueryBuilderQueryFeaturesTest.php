<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class QueryBuilderQueryFeaturesTest extends AbstractIntegrationTestCase
{
    use QueryBuilderTestHelpers;

    public function testWhereGreaterThan(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereGreaterThan('age', 28)
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[1], 'name'));
    }

    public function testWhereLessThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereLessThanOrEqual('age', 30)
            ->orderBy(DB::ascending('age'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhere(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereEqual('name', 'Bob')
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNull(): void
    {
        DB::query('users')->insert(['name' => 'NoEmail', 'email' => null, 'age' => 20]);
        DB::query('users')->insert(['name' => 'HasEmail', 'email' => 'x@x.com', 'age' => 30]);

        $results = DB::query('users')->select('*')->whereNull('email')->get();

        self::assertCount(1, $results);
        self::assertSame('NoEmail', self::col($results[0], 'name'));
    }

    public function testWhereNotNull(): void
    {
        DB::query('users')->insert(['name' => 'NoEmail', 'email' => null, 'age' => 20]);
        DB::query('users')->insert(['name' => 'HasEmail', 'email' => 'x@x.com', 'age' => 30]);

        $results = DB::query('users')->select('*')->whereNotNull('email')->get();

        self::assertCount(1, $results);
        self::assertSame('HasEmail', self::col($results[0], 'name'));
    }

    public function testWhereIn(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereIn('name', ['Alice', 'Charlie'])
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[1], 'name'));
    }

    public function testWhereNotIn(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereNotIn('name', ['Alice', 'Charlie'])
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
    }

    public function testWhereBetween(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereBetween('age', 25, 35)
            ->orderBy(DB::ascending('age'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNested(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->whereNested(function (QueryBuilder $q): QueryBuilder {
                return $q->whereEqual('name', 'Alice')
                    ->orWhereEqual('name', 'Bob');
            })
            ->whereGreaterThan('age', 28)
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testOrderByAsc(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')->orderBy(DB::ascending('age'))->get();

        self::assertSame('Bob', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[2], 'name'));
    }

    public function testOrderByDesc(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')->orderBy(DB::descending('age'))->get();

        self::assertSame('Charlie', self::col($results[0], 'name'));
        self::assertSame('Bob', self::col($results[2], 'name'));
    }

    public function testLimitAndOffset(): void
    {
        $this->seedUsers();

        $results = DB::query('users')->select('*')
            ->orderBy(DB::ascending('name'))
            ->limit(2)
            ->offset(1)
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[1], 'name'));
    }

    public function testCount(): void
    {
        $this->seedUsers();

        self::assertSame(3, DB::query('users')->count());
    }

    public function testDistinct(): void
    {
        DB::query('users')->insertBatch([
            ['name' => 'Alice', 'email' => 'a@e.com', 'age' => 30],
            ['name' => 'Bob', 'email' => 'b@e.com', 'age' => 30],
            ['name' => 'Charlie', 'email' => 'c@e.com', 'age' => 25],
        ]);

        $results = DB::query('users')
            ->select('age')
            ->distinct()
            ->orderBy(DB::ascending('age'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testExistsReturnsTrueWhenRowsMatch(): void
    {
        $this->seedUsers();

        self::assertTrue(
            DB::query('users')->select('*')
                ->whereEqual('name', 'Alice')
                ->exists(),
        );
    }

    public function testDoesntExistReturnsTrueWhenNoRowsMatch(): void
    {
        $this->seedUsers();

        self::assertTrue(
            DB::query('users')->select('*')
                ->whereEqual('name', 'Nobody')
                ->doesntExist(),
        );
    }

    public function testFirstReturnsNullOnEmptyResult(): void
    {
        $result = DB::query('users')->select('*')
            ->whereEqual('name', 'Nobody')
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertNull($result);
    }

    public function testValueReturnsSingleColumn(): void
    {
        $this->seedUsers();

        $name = DB::query('users')
            ->whereEqual('age', 25)
            ->orderBy(DB::ascending('id'))
            ->value('name');

        self::assertSame('Bob', $name);
    }

    public function testPluckReturnsArrayOfValues(): void
    {
        $this->seedUsers();

        $names = DB::query('users')->orderBy(DB::ascending('name'))->pluck('name');

        self::assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testPluckWithKeyReturnsAssociativeArray(): void
    {
        $this->seedUsers();

        $names = DB::query('users')->orderBy(DB::ascending('id'))->pluck('name', 'id');

        self::assertCount(3, $names);
        self::assertSame('Alice', $names[1]);
        self::assertSame('Bob', $names[2]);
        self::assertSame('Charlie', $names[3]);
    }

    public function testCursorIteratesLazily(): void
    {
        $this->seedUsers();

        $names = [];
        foreach (DB::query('users')->select('*')->orderBy(DB::ascending('name'))->cursor() as $row) {
            $names[] = self::col($row, 'name');
        }

        self::assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testInnerJoin(): void
    {
        $this->seedUsersAndOrders();

        $results = DB::query('users')
            ->select('users.name', 'orders.total')
            ->join('orders', ['orders.user_id' => 'users.id'])
            ->orderBy(DB::descending('orders.total'))
            ->get();

        self::assertCount(3, $results);
    }

    public function testLeftJoin(): void
    {
        $this->seedUsersAndOrders();

        $results = DB::query('users')
            ->select('users.name', 'orders.total')
            ->leftJoin('orders', ['orders.user_id' => 'users.id'])
            ->orderBy(DB::ascending('users.name'))
            ->get();

        self::assertCount(4, $results);
    }

    public function testGroupByWithAggregate(): void
    {
        $this->seedUsersAndOrders();

        $grammar = DB::connection()->grammar();

        $results = DB::query('orders')
            ->select('user_id', new RawExpression('COUNT(*) AS ' . $grammar->wrapColumn('order_count')))
            ->groupBy('user_id')
            ->orderBy(DB::ascending('user_id'))
            ->get();

        self::assertCount(2, $results);
        self::assertEquals(2, self::col($results[0], 'order_count'));
        self::assertEquals(1, self::col($results[1], 'order_count'));
    }

    public function testHaving(): void
    {
        $this->seedUsersAndOrders();

        $results = DB::query('orders')
            ->select(
                'user_id',
                new RawExpression('COUNT(*) AS ' . DB::connection()->grammar()->wrapColumn('order_count')),
            )
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > ?', [1])
            ->get();

        self::assertCount(1, $results);
    }

    public function testWhereInWithSubquery(): void
    {
        $this->seedUsersAndOrders();

        $sub = DB::query('orders')
            ->select('user_id');

        $results = DB::query('users')
            ->select('*')
            ->whereInSubquery('id', $sub)
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertSame('Bob', self::col($results[1], 'name'));
    }

    public function testWhereExists(): void
    {
        $this->seedUsersAndOrders();

        $sub = DB::query()
            ->from('orders')
            ->select(new RawExpression('1'))
            ->whereRaw(
                DB::wrapColumn('orders.user_id')
                . ' = ' . DB::wrapColumn('users.id'),
            );

        $results = DB::query('users')
            ->select('*')
            ->whereExists($sub)
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testCteWithJoin(): void
    {
        $this->seedUsersAndOrders();

        $cte = DB::query('orders')
            ->select(new RawExpression(
                $this->quoteIdentifier('user_id') . ', SUM('
                . $this->quoteIdentifier('total') . ') AS '
                . $this->quoteIdentifier('order_total'),
            ))
            ->groupBy('user_id');

        $results = DB::query()
            ->withCte('user_totals', $cte)
            ->from('user_totals')
            ->join('users', ['users.id' => 'user_totals.user_id'])
            ->select('users.name', 'user_totals.order_total')
            ->orderBy(DB::ascending('users.name'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertSame('Bob', self::col($results[1], 'name'));
    }

    public function testUnion(): void
    {
        $this->seedUsers();

        $older = DB::query('users')
            ->select('name')
            ->whereGreaterThan('age', 28);

        $younger = DB::query('users')
            ->select('name')
            ->whereLessThan('age', 30);

        $results = $older->union($younger)->get();

        self::assertGreaterThanOrEqual(3, count($results));
    }

    public function testUnionWithOrderByAndLimit(): void
    {
        $this->seedUsers();

        $older = DB::query('users')
            ->select('name')
            ->whereGreaterThan('age', 28);

        $younger = DB::query('users')
            ->select('name')
            ->whereLessThan('age', 30);

        $results = $older->union($younger)
            ->orderBy(DB::ascending('name'))
            ->limit(2)
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', $results[0]->name);
        self::assertSame('Bob', $results[1]->name);
    }
}
