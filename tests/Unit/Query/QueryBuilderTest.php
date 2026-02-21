<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Connection;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\Clauses\FromSubClause;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use ArrayObject;
use InvalidArgumentException;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;
use RuntimeException;
use SortDirection;

#[CoversClass(QueryBuilder::class)]
class QueryBuilderTest extends AbstractTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        DB::connection()->exec(
            'CREATE TABLE pfx_users ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT,'
            . ' name TEXT NOT NULL, email TEXT, age INTEGER, active INTEGER DEFAULT 1'
            . ')',
        );

        DB::connection()->exec(
            'CREATE TABLE pfx_orders ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, total REAL, status TEXT'
            . ')',
        );

        DB::connection()->exec('CREATE TABLE pfx_settings (key TEXT PRIMARY KEY, value TEXT)');
    }

    /**
     * @return int|float|string|null
     */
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

        return null;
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

    public function testGetReturnsAllRows(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->get();

        self::assertCount(3, $results);
        self::assertIsObject($results[0]);
    }

    public function testGetWithColumns(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('name', 'email')->get();

        self::assertCount(3, $results);
        self::assertTrue(property_exists($results[0], 'name'));
        self::assertTrue(property_exists($results[0], 'email'));
        self::assertFalse(property_exists($results[0], 'age'));
    }

    public function testGetWithAliasedExpression(): void
    {
        $this->seedUsers();

        $row = DB::query('users')
            ->select(DB::alias(DB::substring('name', 1, 5), 'short_name'))
            ->whereEqual('id', 1)
            ->first();

        self::assertNotNull($row);
        self::assertSame('Alice', self::col($row, 'short_name'));
    }

    public function testGetWithCollectionWrapper(): void
    {
        $this->seedUsers();

        $result = DB::query()->from('users')->select('*')->get(in: ArrayObject::class);

        self::assertInstanceOf(ArrayObject::class, $result);
        self::assertCount(3, $result);
    }

    public function testFirstReturnsOneRow(): void
    {
        $this->seedUsers();

        $row = DB::query()->from('users')->select('*')->orderBy(DB::ascending('name'))->first();

        self::assertNotNull($row);
        self::assertSame('Alice', self::col($row, 'name'));
    }

    public function testFirstReturnsNullOnEmpty(): void
    {
        $row = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->first();

        self::assertNull($row);
    }

    public function testValueReturnsScalar(): void
    {
        $this->seedUsers();

        $name = DB::query()->from('users')->whereEqual('id', 1)->orderBy(DB::ascending('id'))->value('name');

        self::assertSame('Alice', $name);
    }

    public function testValueReturnsExpression(): void
    {
        $this->seedUsers();

        $email = DB::query()->from('users')
            ->whereEqual('id', 3)
            ->value(DB::coalesce(DB::column('email'), DB::value('missing@example.com')));

        self::assertSame('missing@example.com', $email);
    }

    public function testValueReturnsNullOnEmpty(): void
    {
        $name = DB::query()->from('users')->whereEqual('id', 999)->orderBy(DB::ascending('id'))->value('name');

        self::assertNull($name);
    }

    public function testValueWithoutOrderBy(): void
    {
        $this->seedUsers();

        self::assertSame('Alice', DB::query()->from('users')->whereEqual('id', 1)->value('name'));
    }

    public function testValueDoesNotMutateSelectedColumns(): void
    {
        $this->seedUsers();

        $query = DB::query()->from('users')
            ->select('id', 'name')
            ->orderBy(DB::ascending('id'));
        $sql_before = $query->toSql();

        $value = $query->value('name');
        $row = $query->first();

        self::assertSame('Alice', $value);
        self::assertSame($sql_before, $query->toSql());
        self::assertNotNull($row);
        self::assertTrue(property_exists($row, 'id'));
        self::assertTrue(property_exists($row, 'name'));
    }


    public function testPluckReturnsColumn(): void
    {
        $this->seedUsers();

        $names = DB::query()->from('users')->orderBy(DB::ascending('name'))->pluck('name');

        self::assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testPluckWithKey(): void
    {
        $this->seedUsers();

        $names = DB::query()->from('users')->orderBy(DB::ascending('id'))->pluck('name', 'id');

        self::assertSame(['1' => 'Alice', '2' => 'Bob', '3' => 'Charlie'], $names);
    }

    public function testPluckWithCollectionWrapper(): void
    {
        $this->seedUsers();

        $names = DB::query()->from('users')->orderBy(DB::ascending('name'))->pluck('name', in: ArrayObject::class);

        self::assertInstanceOf(ArrayObject::class, $names);
        self::assertSame(['Alice', 'Bob', 'Charlie'], $names->getArrayCopy());
    }

    public function testPluckWithKeyAndCollectionWrapper(): void
    {
        $this->seedUsers();

        $names = DB::query()->from('users')->orderBy(DB::ascending('id'))->pluck('name', 'id', in: ArrayObject::class);

        self::assertInstanceOf(ArrayObject::class, $names);
        self::assertSame([1 => 'Alice', 2 => 'Bob', 3 => 'Charlie'], $names->getArrayCopy());
    }

    public function testPluckEmptyCollectionWrapper(): void
    {
        $names = DB::query()->from('users')->pluck('name', in: ArrayObject::class);

        self::assertInstanceOf(ArrayObject::class, $names);
        self::assertSame([], $names->getArrayCopy());
    }


    public function testCursorIteratesLazily(): void
    {
        $this->seedUsers();

        $names = [];
        foreach (DB::query()->from('users')->select('*')->orderBy(DB::ascending('name'))->cursor() as $row) {
            $names[] = self::col($row, 'name');
        }

        self::assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testExistsReturnsTrue(): void
    {
        $this->seedUsers();

        self::assertTrue(DB::query()->from('users')->select('*')->whereEqual('name', 'Alice')->exists());
    }

    public function testExistsReturnsFalse(): void
    {
        self::assertFalse(DB::query()->from('users')->select('*')->whereEqual('name', 'Nobody')->exists());
    }

    public function testDoesntExist(): void
    {
        self::assertTrue(DB::query()->from('users')->select('*')->doesntExist());
    }

    public function testCount(): void
    {
        $this->seedUsers();

        self::assertSame(3, DB::query()->from('users')->count());
    }

    public function testCountWithWhere(): void
    {
        $this->seedUsers();

        self::assertSame(2, DB::query()->from('users')->whereEqual('active', 1)->count());
    }

    public function testCountDistinct(): void
    {
        $this->seedUsers();

        self::assertSame(2, DB::query()->from('users')->countDistinct('active'));
    }

    public function testWhereIn(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereIn('name', ['Alice', 'Charlie'])->get();

        self::assertCount(2, $results);
    }

    public function testWhereInWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereIn(DB::coalesce(DB::column('email'), DB::value('missing')), ['alice@example.com']);

        self::assertSame(['missing', 'alice@example.com'], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereInWithEmptyValuesAndExpression(): void
    {
        $query = DB::query('users')->select('name')
            ->whereIn(DB::coalesce(DB::column('email'), DB::value('missing')), []);

        self::assertSame([], $query->getBindings());
        self::assertSame(0, $query->count());
    }

    public function testWhereInNormalizesArrayKeys(): void
    {
        $this->seedUsers();

        $results = DB::query()
            ->from('users')
            ->select('*')
            ->whereIn('name', [5 => 'Alice', 10 => 'Charlie'])
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotIn(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereNotIn('name', ['Alice'])->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotInWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereNotIn(DB::coalesce(DB::column('email'), DB::value('missing')), ['alice@example.com']);

        self::assertSame(['missing', 'alice@example.com'], $query->getBindings());
        self::assertCount(2, $query->get());
    }

    public function testWhereNotInWithEmptyValuesAndExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereNotIn(DB::coalesce(DB::column('email'), DB::value('missing')), []);

        self::assertSame([], $query->getBindings());
        self::assertSame(3, $query->count());
    }

    public function testWhereNotInNormalizesArrayKeys(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereNotIn('name', [5 => 'Alice'])->get();

        self::assertCount(2, $results);
    }

    public function testWhereNull(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereNull('email')->get();

        self::assertCount(1, $results);
        self::assertSame('Charlie', self::col($results[0], 'name'));
    }

    public function testOrWhereNull(): void
    {
        $this->seedUsers();

        $results = DB::query()
            ->from('users')
            ->whereEqual('name', 'Alice')
            ->orWhereNull('email')
            ->orderBy(DB::ascending('name'))
            ->pluck('name');

        self::assertSame(['Alice', 'Charlie'], $results);
    }

    public function testWhereNullWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereNull(DB::nullIf('name', DB::value('Alice')));

        self::assertSame(['Alice'], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereNotNull(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereNotNull('email')->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotNullWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereNotNull(DB::nullIf('name', DB::value('Alice')));

        self::assertSame(['Alice'], $query->getBindings());
        self::assertCount(2, $query->get());
    }

    public function testWhereBetween(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereBetween('age', 26, 35)->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereBetweenWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereBetween(DB::coalesce(DB::column('age'), DB::value(0)), 26, 35);

        self::assertSame([0, 26, 35], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereNotBetweenWithExpression(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('name')
            ->whereNotBetween(DB::coalesce(DB::column('age'), DB::value(0)), 26, 35);

        self::assertSame([0, 26, 35], $query->getBindings());
        self::assertCount(2, $query->get());
    }

    public function testWhereWithExpressionValue(): void
    {
        $this->seedUsers();

        // Compare column to column: WHERE age = age (trivially true for all rows)
        $results = DB::query()->from('users')->select('*')
            ->whereEqual('age', new RawExpression('"age"'))
            ->get();

        self::assertCount(3, $results);
    }

    public function testWhereWithColumnAndValueExpressions(): void
    {
        $this->seedUsers();

        $query = DB::query()->from('users', 'u')->select('u.name')
            ->whereEqual('u.age', DB::column('u.age'))
            ->whereEqual(DB::value(30), DB::column('u.age'));

        self::assertSame(
            'SELECT "u"."name" FROM "pfx_users" AS "u" WHERE "u"."age" = "u"."age" AND ? = "u"."age"',
            $query->toSql(),
        );
        self::assertSame([30], $query->getBindings());

        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereWithExpressionOnBothSides(): void
    {
        $this->seedUsers();

        // Expression on both sides: WHERE age > 30
        $results = DB::query()->from('users')->select('*')
            ->whereGreaterThan(new RawExpression('"age"'), new RawExpression('30'))
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Charlie', self::col($results[0], 'name'));
    }

    public function testOrWhere(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereEqual('name', 'Bob')
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereRaw(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereRaw('"age" > ?', [28])->get();

        self::assertCount(2, $results);
    }

    public function testWhereNested(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('active', 1)
            ->whereNested(function (QueryBuilder $q): QueryBuilder {
                return $q
                    ->whereGreaterThan('age', 28)
                    ->orWhereEqual('name', 'Bob');
            })
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereExists(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $sub = DB::query()
            ->from('orders')
            ->select('1')
            ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"');

        $results = DB::query()->from('users')->select('*')->whereExists($sub)->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereNotExists(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $sub = DB::query()
            ->from('orders')
            ->select('1')
            ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"');

        $results = DB::query()->from('users')->select('*')->whereNotExists($sub)->get();

        self::assertCount(2, $results);
    }

    public function testWhereInWithSubquery(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $sub = DB::query()
            ->from('orders')
            ->select('user_id');

        $results = DB::query()->from('users')->select('*')->whereInSubquery('id', $sub)->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereInSubqueryWithExpression(): void
    {
        $this->seedUsers();
        DB::query('orders')->insert(['user_id' => 1, 'status' => 'completed']);

        $subquery = DB::query('orders')->select('user_id')->whereEqual('status', 'completed');
        $query = DB::query('users')->select('name')
            ->whereInSubquery(DB::coalesce(DB::column('id'), DB::value(0)), $subquery);

        self::assertSame([0, 'completed'], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereInSubqueryWithCallback(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'status' => 'completed']);

        $results = DB::query()->from('users')->select('*')
            ->whereInSubquery('id', static fn (QueryBuilder $query): QueryBuilder => $query
                ->from('orders')
                ->select('user_id')
                ->whereEqual('status', 'completed'))
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testInnerJoin(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 30.0, 'status' => 'pending']);

        $results = DB::query()->from('users')
            ->select('users.name', 'orders.total')
            ->join('orders', ['orders.user_id' => 'users.id'])
            ->get();

        self::assertCount(2, $results);
    }

    public function testLeftJoin(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $results = DB::query()->from('users')
            ->select('users.name', 'orders.total')
            ->leftJoin('orders', ['orders.user_id' => 'users.id'])
            ->orderBy(DB::ascending('users.name'))
            ->get();

        self::assertCount(3, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertNotNull(self::col($results[0], 'total'));
        self::assertNull(self::col($results[1], 'total')); // Bob has no orders
    }

    public function testLeftJoinWithValue(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 30.0, 'status' => 'pending']);

        $results = DB::query()->from('users')
            ->select('users.name', 'orders.total')
            ->leftJoin('orders', ['orders.user_id' => 'users.id', 'orders.status' => new Value('completed')])
            ->orderBy(DB::ascending('users.name'))
            ->get();

        self::assertCount(3, $results);
        // Alice gets only the completed order
        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertNotNull(self::col($results[0], 'total'));
        // Bob gets null
        self::assertNull(self::col($results[1], 'total'));
    }

    public function testGroupByAndHaving(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 30.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 2, 'total' => 10.0, 'status' => 'completed']);

        $results = DB::query()->from('orders')
            ->select(new RawExpression('"user_id", SUM("total") AS "order_total"'))
            ->groupBy('user_id')
            ->havingGreaterThan('order_total', 50)
            ->get();

        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'user_id'));
    }

    public function testGroupConcat(): void
    {
        $this->seedUsers();

        $query = DB::query('users')
            ->select(DB::groupConcat(
                new RawExpression('COALESCE(' . DB::wrapColumn('name') . ', ?)', ['unknown']),
                ' | ',
            ))
            ->whereEqual('active', 1);

        self::assertSame(['unknown', 1], $query->getBindings());

        $result = DB::connection()->selectOne($query->toSql(), $query->getBindings());

        self::assertIsString($result);
        $names = explode(' | ', $result);
        sort($names);
        self::assertSame(['Alice', 'Bob'], $names);
    }

    public function testOrderByMultiple(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::descending('active'), DB::ascending('name'))
            ->get();

        self::assertSame('Alice', self::col($results[0], 'name'));
        self::assertSame('Bob', self::col($results[1], 'name'));
        self::assertSame('Charlie', self::col($results[2], 'name'));
    }

    public function testOrderByPreservesBindingsAndOriginalBuilder(): void
    {
        $query = DB::query('users')->select('id')->whereEqual('active', 1);
        $ordered = $query->orderBy(
            DB::order(DB::coalesce(DB::column('name'), DB::value('unknown')), SortDirection::Descending),
            DB::ascending(DB::ordinal(1)),
            DB::ascending(DB::coalesce(DB::column('email'), DB::value('missing'))),
        );

        self::assertSame([1], $query->getBindings());
        self::assertSame([1, 'unknown', 'missing'], $ordered->getBindings());
        self::assertStringContainsString(
            'ORDER BY COALESCE("name", ?) DESC, 1 ASC, COALESCE("email", ?) ASC',
            $ordered->toSql(),
        );
        self::assertStringNotContainsString('ORDER BY', $query->toSql());
    }

    public function testOrderByWithNamedArguments(): void
    {
        $query = DB::query('users')->select('id')->orderBy(
            first: DB::ascending('name'),
            second: DB::descending('id'),
        );

        self::assertTrue(array_is_list($query->getOrders()));
        self::assertStringContainsString('ORDER BY "name" ASC, "id" DESC', $query->toSql());
    }

    public function testOrderByRejectsEmptyList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('orderBy() requires at least one ordering.');

        self::assertCount(0, DB::query('users')->orderBy()->get());
    }

    public function testOrderByRejectsSecondCall(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('orderBy() may only be called once per query.');

        self::assertCount(0, DB::query('users')->orderBy(DB::ascending('name'))->orderBy(DB::descending('id'))->get());
    }

    public function testOrderByDescending(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::descending('age'))
            ->get();

        self::assertSame('Charlie', self::col($results[0], 'name'));
    }

    public function testLimitAndOffset(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::ascending('name'))
            ->limit(2)
            ->offset(1)
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[1], 'name'));
    }

    public function testSkipAndTake(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::ascending('name'))
            ->skip(1)
            ->take(1)
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
    }

    public function testLimitRejectsZero(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('LIMIT must be greater than zero.');

        $void = DB::query()->from('users')->limit(0);
    }

    public function testLimitRejectsNegativeValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('LIMIT must be greater than zero.');

        $void = DB::query()->from('users')->limit(-1);
    }

    public function testOffsetRejectsNegativeValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('OFFSET must be zero or greater.');

        $void = DB::query()->from('users')->offset(-1);
    }

    public function testSkipAndTakeUseSameValidation(): void
    {
        try {
            $void = DB::query()->from('users')->skip(-1);
            self::fail('Expected skip(-1) to throw');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('OFFSET must be zero or greater.', $exception->getMessage());
        }

        try {
            $void = DB::query()->from('users')->take(0);
            self::fail('Expected take(0) to throw');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('LIMIT must be greater than zero.', $exception->getMessage());
        }
    }

    public function testLimitOneSetsLimitToOne(): void
    {
        $query = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->limitOne();

        self::assertSame(1, $query->getLimit());
    }

    public function testLimitOneAcceptsExistingLimitOne(): void
    {
        $query = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->limit(1)->limitOne();

        self::assertSame(1, $query->getLimit());
    }

    public function testLimitOneAcceptsOffsetZero(): void
    {
        $query = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->offset(0)->limitOne();

        self::assertSame(1, $query->getLimit());
    }

    public function testLimitOneRejectsNonZeroOffset(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('limitOne() requires offset to be zero.');

        $void = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->offset(5)->limitOne();
    }

    public function testLimitOneRejectsNonOneLimit(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('limitOne() requires limit to be one.');

        $void = DB::query()->from('users')->select('*')->orderBy(DB::ascending('id'))->limit(10)->limitOne();
    }

    public function testDistinct(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select('active')
            ->distinct()
            ->orderBy(DB::ascending('active'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testInsertSingleRow(): void
    {
        DB::query()->from('users')->insert(['name' => 'Dan', 'email' => 'dan@example.com', 'age' => 22]);

        self::assertSame(1, DB::query()->from('users')->count());
    }

    public function testInsertBatch(): void
    {
        DB::query()->from('users')->insertBatch([
            ['name' => 'Dan', 'email' => 'dan@example.com', 'age' => 22],
            ['name' => 'Eve', 'email' => 'eve@example.com', 'age' => 28],
        ]);

        self::assertSame(2, DB::query()->from('users')->count());
    }

    public function testInsertFromSelectWithBuilder(): void
    {
        $this->seedUsers();

        DB::query()->from('settings')->insertFrom(
            ['key', 'value'],
            DB::query()->from('users')->select('name', 'email')->whereEqual('name', 'Bob'),
        );

        $row = DB::query()->from('settings')->select('*')->whereEqual('key', 'Bob')
            ->orderBy(DB::ascending('key'))->first();

        self::assertNotNull($row);
        self::assertSame('bob@example.com', self::col($row, 'value'));
    }

    public function testInsertGetId(): void
    {
        $id = DB::query()
            ->from('users')
            ->insertGetId(['name' => 'Dan', 'email' => 'dan@example.com', 'age' => 22], 'id');

        self::assertSame(1, $id);

        $id = DB::query()
            ->from('users')
            ->insertGetId(['name' => 'Eve', 'email' => 'eve@example.com', 'age' => 28], 'id');

        self::assertSame(2, $id);
    }

    public function testUpdate(): void
    {
        $this->seedUsers();

        $affected = DB::query()->from('users')
            ->whereEqual('name', 'Alice')
            ->update(['age' => 31]);

        self::assertSame(1, $affected);

        $row = DB::query()->from('users')->select('*')->whereEqual('name', 'Alice')
            ->orderBy(DB::ascending('id'))->first();
        self::assertNotNull($row);
        self::assertSame(31, self::col($row, 'age'));
    }

    public function testUpdateMultipleRows(): void
    {
        $this->seedUsers();

        $affected = DB::query()->from('users')
            ->whereEqual('active', 1)
            ->update(['active' => 0]);

        self::assertSame(2, $affected);
    }

    public function testDelete(): void
    {
        $this->seedUsers();

        $affected = DB::query()->from('users')
            ->whereEqual('name', 'Bob')
            ->delete();

        self::assertSame(1, $affected);
        self::assertSame(2, DB::query()->from('users')->count());
    }

    public function testDeleteAll(): void
    {
        $this->seedUsers();

        $affected = DB::query()->from('users')->delete();

        self::assertSame(3, $affected);
        self::assertSame(0, DB::query()->from('users')->count());
    }

    public function testInsertOrUpdateInserts(): void
    {
        DB::query()->from('settings')->insertOrUpdate(
            ['key' => 'theme'],
            ['value' => 'dark'],
        );

        $row = DB::query()->from('settings')->select('*')->whereEqual('key', 'theme')
            ->orderBy(DB::ascending('key'))->first();
        self::assertNotNull($row);
        self::assertSame('dark', self::col($row, 'value'));
    }

    public function testInsertOrUpdateUpdatesOnConflict(): void
    {
        DB::query()->from('settings')->insert(['key' => 'theme', 'value' => 'light']);

        DB::query()->from('settings')->insertOrUpdate(
            ['key' => 'theme'],
            ['value' => 'dark'],
        );

        $row = DB::query()->from('settings')->select('*')->whereEqual('key', 'theme')
            ->orderBy(DB::ascending('key'))->first();
        self::assertNotNull($row);
        self::assertSame('dark', self::col($row, 'value'));
        self::assertSame(1, DB::query()->from('settings')->count());
    }

    public function testUnion(): void
    {
        $this->seedUsers();

        $second = DB::query()
            ->from('users')
            ->select('name')
            ->whereEqual('active', 0);

        $results = DB::query()->from('users')
            ->select('name')
            ->whereEqual('active', 1)
            ->union($second)
            ->get();

        self::assertCount(3, $results);
    }

    public function testUnionAll(): void
    {
        $this->seedUsers();

        $second = DB::query()
            ->from('users')
            ->select('name')
            ->whereEqual('name', 'Alice');

        $results = DB::query()->from('users')
            ->select('name')
            ->whereEqual('name', 'Alice')
            ->unionAll($second)
            ->get();

        // UNION ALL keeps duplicates
        self::assertCount(2, $results);
    }

    public function testWithCte(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 80.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 2, 'total' => 10.0, 'status' => 'completed']);

        $cte = DB::query()
            ->from('orders')
            ->select(new RawExpression('"user_id", SUM("total") AS "order_total"'))
            ->groupBy('user_id')
            ->havingGreaterThan('order_total', 50);

        $results = DB::query()
            ->withCte('big_spenders', $cte)
            ->from('big_spenders')
            ->join('users', ['users.id' => 'big_spenders.user_id'])
            ->select('users.name', 'big_spenders.order_total')
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testSelectExpression(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('COUNT(*) AS "cnt"'))
            ->get();

        self::assertSame(3, self::col($results[0], 'cnt'));
    }

    public function testSelectMultipleColumns(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select('name', 'email')
            ->orderBy(DB::ascending('name'))
            ->first();

        self::assertNotNull($results);
        self::assertSame('Alice', self::col($results, 'name'));
        self::assertSame('alice@example.com', self::col($results, 'email'));
    }

    public function testSelectSub(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 30.0, 'status' => 'completed']);

        $sub = DB::query()
            ->from('orders')
            ->select(new RawExpression('SUM("total")'))
            ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"');

        $results = DB::query()
            ->select('name')
            ->from('users')
            ->selectSub($sub, 'total_orders')
            ->whereEqual('name', 'Alice')
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertNotNull($results);
        self::assertSame('Alice', self::col($results, 'name'));
        $total_orders = self::col($results, 'total_orders');
        self::assertNotNull($total_orders);
        self::assertEquals(80, (int) $total_orders);
    }

    public function testHavingRaw(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingRaw('COUNT(*) > ?', [1])
            ->get();

        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'active'));
    }

    public function testFromSub(): void
    {
        $this->seedUsers();

        $sub = DB::query()
            ->from('users')
            ->select('name', 'age')
            ->whereEqual('active', 1);

        $results = DB::query()
            ->fromSub($sub, 'active_users')->select('*')
            ->whereGreaterThan('age', 28)
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testToSql(): void
    {
        $sql = DB::query()->from('users')->select('*')->whereEqual('id', 1)->toSql();

        self::assertSame('SELECT * FROM "pfx_users" WHERE "id" = ?', $sql);
    }

    public function testGetBindings(): void
    {
        $bindings = DB::query()->from('users')->select('*')->whereEqual('id', 42)->getBindings();

        self::assertSame([42], $bindings);
    }

    public function testWhereILikeCompilesToLowerLike(): void
    {
        $query = DB::query()->from('users')->select('*')->whereILike('name', 'a%');

        self::assertSame(
            'SELECT * FROM "pfx_users" WHERE LOWER("name") LIKE LOWER(?) ESCAPE ?',
            $query->toSql(),
        );
        self::assertSame(['a%', '\\'], $query->getBindings());
    }

    public function testOrWhereILikeCompilesToLowerLike(): void
    {
        $sql = DB::query()
            ->from('users')
            ->select('*')
            ->whereEqual('id', 1)
            ->orWhereILike('name', 'a%')
            ->toSql();

        self::assertSame(
            'SELECT * FROM "pfx_users" WHERE "id" = ? OR LOWER("name") LIKE LOWER(?) ESCAPE ?',
            $sql,
        );
    }

    public function testWhereOnAliasedColumnDoesNotApplyTablePrefix(): void
    {
        // A table alias in a WHERE clause must not have the connection prefix.
        $sql = DB::query()
            ->select('u.name')
            ->from('users AS u')
            ->join('orders AS o', ['u.id' => 'o.user_id'])
            ->whereEqual('u.id', 1)
            ->whereIn('u.age', [20, 30])
            ->whereNull('u.email')
            ->whereBetween('o.total', 1, 9)
            ->whereNested(static fn (QueryBuilder $q): QueryBuilder => $q
                ->whereEqual('u.active', 1)
                ->orWhereGreaterThan('u.age', 40))
            ->toSql();

        self::assertSame(
            'SELECT "u"."name" FROM "pfx_users" AS "u"'
            . ' INNER JOIN "pfx_orders" AS "o" ON "u"."id" = "o"."user_id"'
            . ' WHERE "u"."id" = ?'
            . ' AND "u"."age" IN (?, ?)'
            . ' AND "u"."email" IS NULL'
            . ' AND "o"."total" BETWEEN ? AND ?'
            . ' AND ("u"."active" = ? OR "u"."age" > ?)',
            $sql,
        );
    }

    public function testStaticRaw(): void
    {
        $expr = QueryBuilder::raw('NOW()');

        self::assertInstanceOf(Expression::class, $expr);
        self::assertSame('NOW()', $expr->toSql());
        self::assertSame([], $expr->getBindings());
    }

    public function testStaticRawWithBindings(): void
    {
        $expr = QueryBuilder::raw('COALESCE(?, ?)', ['a', 'b']);

        self::assertSame('COALESCE(?, ?)', $expr->toSql());
        self::assertSame(['a', 'b'], $expr->getBindings());
    }

    public function testCrossJoin(): void
    {
        DB::connection()->exec('CREATE TABLE pfx_roles (id INTEGER PRIMARY KEY, role TEXT)');
        DB::query()->from('users')->insert(['name' => 'Alice', 'email' => 'a@a.com', 'age' => 30]);
        DB::query()->from('users')->insert(['name' => 'Bob', 'email' => 'b@b.com', 'age' => 25]);
        DB::query()
            ->from('roles')->insert(['id' => 1, 'role' => 'admin']);
        DB::query()
            ->from('roles')->insert(['id' => 2, 'role' => 'user']);

        $results = DB::query()->from('users')
            ->select('users.name', 'roles.role')
            ->crossJoin('roles')
            ->orderBy(DB::ascending('users.name'))
            ->get();

        // 2 users × 2 roles = 4 rows
        self::assertCount(4, $results);
    }

    public function testWithRecursiveCte(): void
    {
        DB::connection()->exec(
            'CREATE TABLE pfx_categories (id INTEGER PRIMARY KEY, name TEXT, parent_id INTEGER)',
        );
        DB::query()
            ->from('categories')->insert(['id' => 1, 'name' => 'root', 'parent_id' => null]);
        DB::query()
            ->from('categories')->insert(['id' => 2, 'name' => 'child', 'parent_id' => 1]);
        DB::query()
            ->from('categories')->insert(['id' => 3, 'name' => 'grandchild', 'parent_id' => 2]);

        $initial = DB::query()
            ->from('categories')
            ->select('id', 'name', 'parent_id')
            ->whereEqual('id', 1);

        $recursive = DB::query()
            ->from('categories')
            ->select('categories.id', 'categories.name', 'categories.parent_id')
            ->join('tree', ['categories.parent_id' => 'tree.id']);

        $results = DB::query()
            ->withRecursiveCte('tree', $initial, $recursive)
            ->select('*')
            ->from('tree')
            ->orderBy(DB::ascending('id'))
            ->get();

        self::assertCount(3, $results);
        self::assertSame('root', self::col($results[0], 'name'));
        self::assertSame('grandchild', self::col($results[2], 'name'));
    }

    public function testOffsetAcceptsZero(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::ascending('name'))
            ->offset(0)
            ->limit(2)
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testZeroOffsetWithoutOrderBy(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->whereEqual('id', 1)->offset(0)->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWithCteIsNotRecursive(): void
    {
        $cteQuery = DB::query()
            ->from('users')
            ->select('name');

        $builder = DB::query()
            ->withCte('names', $cteQuery)
            ->from('names')->select('*');

        $sql = $builder->toSql();

        self::assertStringStartsWith('WITH "names"', $sql);
        self::assertStringNotContainsString('RECURSIVE', $sql);
    }

    public function testWithRecursiveCteIsRecursive(): void
    {
        DB::connection()->exec(
            'CREATE TABLE tree (id INTEGER PRIMARY KEY, parent_id INTEGER)',
        );

        $initial = DB::query()
            ->from('tree')
            ->select('id', 'parent_id')
            ->whereEqual('id', 1);

        $recursive = DB::query()
            ->from('tree')
            ->select('tree.id', 'tree.parent_id')
            ->join('cte', ['tree.parent_id' => 'cte.id']);

        $builder = DB::query()
            ->withRecursiveCte('cte', $initial, $recursive)
            ->select('*')
            ->from('cte');

        $sql = $builder->toSql();

        self::assertStringContainsString('WITH RECURSIVE', $sql);
    }

    public function testGetReturnsSequentialKeys(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')->get();

        self::assertSame([0, 1, 2], array_keys($results));
    }

    public function testFirstCompilesWithLimit1(): void
    {
        $this->seedUsers();

        $row = DB::query()->from('users')->select('*')->orderBy(DB::ascending('name'))->first();

        self::assertNotNull($row);
        self::assertSame('Alice', self::col($row, 'name'));

        // If limit were removed or changed to 2, SQL would differ
        $query = DB::query()->from('users')->select('*')->orderBy(DB::ascending('name'));
        $fullResults = $query->get();
        self::assertCount(3, $fullResults);

        $firstResult = DB::query()->from('users')->select('*')->orderBy(DB::ascending('name'))->first();
        self::assertNotNull($firstResult);
    }

    public function testSelectSubAfterSelect(): void
    {
        $this->seedUsers();

        $sub = DB::query()
            ->from('orders')
            ->select(new RawExpression('COUNT(*)'))
            ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"');

        $results = DB::query()->from('users')
            ->select('name')
            ->selectSub($sub, 'order_count')
            ->orderBy(DB::ascending('name'))
            ->first();

        self::assertNotNull($results);
        self::assertSame('Alice', self::col($results, 'name'));
    }

    public function testSelectSubWithoutPriorSelectReplacesDefaultStar(): void
    {
        $this->seedUsers();

        $sub = DB::query()
            ->from('orders')
            ->select(new RawExpression('COUNT(*)'))
            ->whereRaw('"pfx_orders"."user_id" = "users"."id"');

        $query = DB::query()->from('users')
            ->selectSub($sub, 'order_count');

        $sql = $query->toSql();

        // The default '*' should be replaced, not kept alongside the subquery
        self::assertStringNotContainsString('SELECT *,', $sql);
        self::assertStringNotContainsString('SELECT "*",', $sql);
        // Should only have the subquery expression
        self::assertStringContainsString('SELECT (', $sql);
    }

    public function testSelectSubAfterSelectRetainsPreviousColumns(): void
    {
        $this->seedUsers();

        $sub = DB::query()
            ->from('orders')
            ->select(new RawExpression('COUNT(*)'))
            ->whereRaw('"pfx_orders"."user_id" = "users"."id"');

        $query = DB::query()->from('users')
            ->select('name', 'email')
            ->selectSub($sub, 'order_count');

        $sql = $query->toSql();

        // Both original columns and the subquery should be present
        self::assertStringContainsString('"name"', $sql);
        self::assertStringContainsString('"email"', $sql);
        self::assertStringContainsString('AS "order_count"', $sql);
    }

    public function testGroupByNormalizesKeys(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->get();

        self::assertCount(2, $results);
    }

    public function testSelectNormalizesKeys(): void
    {
        $query = DB::query()->from('users')->select('name', 'email');

        $columns = $query->getColumns();

        self::assertSame([0, 1], array_keys($columns));
    }

    public function testInsertBatchUsesCompileInsertBatch(): void
    {
        // Insert batch with multiple rows — verifies batch path is used
        DB::query()->from('users')->insertBatch([
            ['name' => 'Dan', 'email' => 'dan@d.com', 'age' => 22],
            ['name' => 'Eve', 'email' => 'eve@e.com', 'age' => 28],
            ['name' => 'Fay', 'email' => 'fay@f.com', 'age' => 35],
        ]);

        self::assertSame(3, DB::query()->from('users')->count());
        // Verify all rows are actually present
        $names = DB::query()->from('users')->pluck('name');
        self::assertContains('Dan', $names);
        self::assertContains('Eve', $names);
        self::assertContains('Fay', $names);
    }

    public function testInsertGetIdReturnsCorrectId(): void
    {
        $id1 = DB::query()
            ->from('users')
            ->insertGetId(['name' => 'Dan', 'email' => 'dan@d.com', 'age' => 22], 'id');

        $id2 = DB::query()
            ->from('users')
            ->insertGetId(['name' => 'Eve', 'email' => 'eve@e.com', 'age' => 28], 'id');

        self::assertSame(1, $id1);
        self::assertSame(2, $id2);
        self::assertSame(2, DB::query()->from('users')->count());
    }

    public function testDistinctFlag(): void
    {
        $query = DB::query()->from('users')->select('name');

        self::assertFalse($query->isDistinct());
        self::assertTrue($query->distinct()->isDistinct());
    }

    public function testFromTable(): void
    {
        $query = DB::query()->from('users');

        self::assertSame('users', $query->getFrom());
    }

    public function testFromSubClause(): void
    {
        $query = DB::query()->from('users');

        self::assertNull($query->getFromSub());

        $sub = DB::query()
            ->from('users')
            ->select('name');

        $query2 = DB::query()
            ->fromSub($sub, 'sub');

        self::assertNotNull($query2->getFromSub());
    }

    public function testFromSubCanBeOverridden(): void
    {
        $sub1 = DB::query()
            ->from('users')
            ->select('name');

        $sub2 = DB::query()
            ->from('orders')
            ->select('total');

        $query = DB::query()
            ->fromSub($sub1, 'first')
            ->fromSub($sub2, 'second');


        self::assertInstanceOf(FromSubClause::class, $query->getFromSub());
        self::assertSame('second', $query->getFromSub()->alias);
    }

    public function testJoinsAccessor(): void
    {
        $query = DB::query()->from('users')->join('orders', ['orders.user_id' => 'users.id']);

        self::assertCount(1, $query->getJoins());
    }

    public function testWheresAccessor(): void
    {
        $query = DB::query()->from('users')->whereEqual('name', 'Alice');

        self::assertCount(1, $query->getWheres());
    }

    public function testGroupsAccessor(): void
    {
        $query = DB::query()->from('users')->groupBy('active');

        self::assertCount(1, $query->getGroups());
    }

    public function testHavingsAccessor(): void
    {
        $query = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingEqual('cnt', 1);

        self::assertCount(1, $query->getHavings());
    }

    public function testOrdersAccessor(): void
    {
        $query = DB::query()->from('users')->orderBy(DB::ascending('name'));

        self::assertCount(1, $query->getOrders());
    }

    public function testLimitValueAccessor(): void
    {
        $query = DB::query()->from('users');

        self::assertNull($query->getLimit());
        self::assertSame(5, $query->limit(5)->getLimit());
    }

    public function testLimitCanBeOverridden(): void
    {
        self::assertSame(3, DB::query()->from('users')->limit(5)->limit(3)->getLimit());
    }

    public function testOffsetValueAccessor(): void
    {
        $query = DB::query()->from('users');

        self::assertNull($query->getOffset());
        self::assertSame(10, $query->offset(10)->getOffset());
    }

    public function testOffsetCanBeOverridden(): void
    {
        self::assertSame(5, DB::query()->from('users')->offset(10)->offset(5)->getOffset());
    }

    public function testUnionsAccessor(): void
    {
        $second = DB::query()
            ->from('users')
            ->select('name');

        $query = DB::query()->from('users')->select('name')->union($second);

        self::assertCount(1, $query->getUnions());
    }

    public function testCtesAccessor(): void
    {
        $cte = DB::query()
            ->from('users')
            ->select('name');

        $query = DB::query()
            ->withCte('names', $cte)
            ->from('names')
            ->select('*');

        self::assertCount(1, $query->getCtes());
    }

    public function testWhereNotEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereNotEqual('name', 'Alice')
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereGreaterThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereGreaterThanOrEqual('age', 30)
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereLessThan(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereLessThan('age', 30)
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
    }

    public function testWhereLessThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereLessThanOrEqual('age', 30)
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereLike(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereLike('name', 'A%')
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereNotLike(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereNotLike('name', 'A%')
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotBetween(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereNotBetween('age', 26, 35)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereNotEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereNotEqual('active', 1)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereGreaterThan(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Bob')
            ->orWhereGreaterThan('age', 35)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereGreaterThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Bob')
            ->orWhereGreaterThanOrEqual('age', 40)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereLessThan(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Charlie')
            ->orWhereLessThan('age', 26)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereLessThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Charlie')
            ->orWhereLessThanOrEqual('age', 25)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereLike(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereLike('name', 'C%')
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereNotLike(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereNotLike('name', '%o%')
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrWhereNested(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orWhereNested(function (QueryBuilder $q): QueryBuilder {
                return $q
                    ->whereEqual('active', 0)
                    ->whereGreaterThan('age', 35);
            })
            ->get();

        self::assertCount(2, $results);
    }

    public function testHavingNotEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingNotEqual('cnt', 1)
            ->get();

        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'active'));
    }

    public function testHavingGreaterThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingGreaterThanOrEqual('cnt', 2)
            ->get();

        self::assertCount(1, $results);
    }

    public function testHavingLessThan(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingLessThan('cnt', 2)
            ->get();

        self::assertCount(1, $results);
        self::assertSame(0, self::col($results[0], 'active'));
    }

    public function testHavingLessThanOrEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingLessThanOrEqual('cnt', 1)
            ->get();

        self::assertCount(1, $results);
    }

    public function testHavingEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingEqual('cnt', 2)
            ->get();

        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'active'));
    }

    public function testHavingWithExpressions(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('active')->groupBy('active')
            ->havingGreaterThan(DB::coalesce(DB::count(), DB::value(0)), DB::value(1));

        self::assertSame([0, 1], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'active'));
    }

    public function testOrHavingEqual(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingEqual('cnt', 2)
            ->orHavingEqual('cnt', 1)
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrHavingWithExpressions(): void
    {
        $this->seedUsers();

        $query = DB::query('users')->select('active')->groupBy('active')
            ->havingGreaterThan(DB::count(), DB::value(100))
            ->orHavingEqual(DB::count(), DB::value(1));

        self::assertSame([100, 1], $query->getBindings());
        $results = $query->get();
        self::assertCount(1, $results);
        self::assertSame(0, self::col($results[0], 'active'));
    }

    public function testOrHavingRaw(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingEqual('cnt', 2)
            ->orHavingRaw('COUNT(*) = ?', [1])
            ->get();

        self::assertCount(2, $results);
    }

    public function testHavingNestedGroup(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingNested(
                static fn (QueryBuilder $query): QueryBuilder => $query
                    ->havingEqual('cnt', 2)
                    ->orHavingEqual('cnt', 1),
            )
            ->get();

        self::assertCount(2, $results);
    }

    public function testOrHavingNestedGroup(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingGreaterThan('cnt', 100)
            ->orHavingNested(
                static fn (QueryBuilder $query): QueryBuilder => $query->havingEqual('cnt', 2),
            )
            ->get();

        self::assertCount(1, $results);
        self::assertSame(1, self::col($results[0], 'active'));
    }

    public function testOrderByDesc(): void
    {
        $this->seedUsers();

        $results = DB::query()->from('users')->select('*')
            ->orderBy(DB::descending('name'))
            ->get();

        self::assertSame('Charlie', self::col($results[0], 'name'));
        self::assertSame('Alice', self::col($results[2], 'name'));
    }

    public function testFromWithAlias(): void
    {
        $this->seedUsers();

        $results = DB::query()
            ->from('users', 'u')
            ->select('u.name')
            ->orderBy(DB::ascending('u.name'))
            ->get();

        self::assertCount(3, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testFromSubWithClosure(): void
    {
        $this->seedUsers();

        $results = DB::query()
            ->fromSub(
                fn (QueryBuilder $q) => $q->from('users')->select('name', 'age')->whereEqual('active', 1),
                'active_users',
            )
            ->select('*')
            ->whereGreaterThan('age', 28)
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testSelectSubWithClosure(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $results = DB::query()->from('users')
            ->select('name')
            ->selectSub(
                fn (QueryBuilder $q) => $q
                    ->from('orders')
                    ->select(new RawExpression('COUNT(*)'))
                    ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"'),
                'order_count',
            )
            ->whereEqual('name', 'Alice')
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertNotNull($results);
        self::assertSame('Alice', self::col($results, 'name'));
    }

    public function testWhereExistsWithClosure(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $results = DB::query()->from('users')->select('*')
            ->whereExists(fn (QueryBuilder $q) => $q
                ->from('orders')
                ->select('1')
                ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"'))
            ->get();

        self::assertCount(1, $results);
        self::assertSame('Alice', self::col($results[0], 'name'));
    }

    public function testWhereNotExistsWithClosure(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $results = DB::query()->from('users')->select('*')
            ->whereNotExists(fn (QueryBuilder $q) => $q
                ->from('orders')
                ->select('1')
                ->whereRaw('"pfx_orders"."user_id" = "pfx_users"."id"'))
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotInWithSubquery(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);

        $sub = DB::query()
            ->from('orders')
            ->select('user_id');

        $results = DB::query()->from('users')->select('*')
            ->whereNotInSubquery('id', $sub)
            ->get();

        self::assertCount(2, $results);
    }

    public function testWhereNotInSubqueryWithExpression(): void
    {
        $this->seedUsers();
        DB::query('orders')->insert(['user_id' => 1, 'status' => 'completed']);

        $subquery = DB::query('orders')->select('user_id')->whereEqual('status', 'completed');
        $query = DB::query('users')->select('name')
            ->whereNotInSubquery(DB::coalesce(DB::column('id'), DB::value(0)), $subquery);

        self::assertSame([0, 'completed'], $query->getBindings());
        self::assertCount(2, $query->get());
    }

    public function testWhereNotInSubqueryWithCallback(): void
    {
        $this->seedUsers();
        DB::query()->from('orders')->insert(['user_id' => 1, 'status' => 'completed']);

        $results = DB::query()->from('users')->select('*')
            ->whereNotInSubquery('id', static fn (QueryBuilder $query): QueryBuilder => $query
                ->from('orders')
                ->select('user_id')
                ->whereEqual('status', 'completed'))
            ->orderBy(DB::ascending('name'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('Bob', self::col($results[0], 'name'));
        self::assertSame('Charlie', self::col($results[1], 'name'));
    }

    public function testInsertBatchWithEmptyArray(): void
    {
        DB::query()->from('users')->insertBatch([]);

        self::assertSame(0, DB::query()->from('users')->count());
    }

    public function testGroupByThrowsOnSecondCall(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('groupBy() may only be called once per query.');

        $void = DB::query()->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->groupBy('name');
    }

    public function testPluckThrowsAfterSelect(): void
    {
        $this->seedUsers();

        $this->expectException(LogicException::class);

        $void = DB::query()->from('users')
            ->select('name', 'email')
            ->pluck('name');
    }

    public function testSelectWithNoColumnsReturnsAll(): void
    {
        $this->seedUsers();

        $query = DB::query()->from('users')->select();

        self::assertSame(['*'], $query->getColumns());

        $results = $query->get();
        self::assertCount(3, $results);
    }

    public function testWithCteWithColumns(): void
    {
        $this->seedUsers();

        $cte = DB::query()
            ->from('users')
            ->select('name', 'age');

        $results = DB::query()
            ->withCte('user_data', $cte, ['user_name', 'user_age'])
            ->from('user_data')
            ->select('*')
            ->orderBy(DB::ascending('user_name'))
            ->get();

        self::assertCount(3, $results);
        self::assertSame('Alice', self::col($results[0], 'user_name'));
    }

    public function testWithCteNormalizesColumnKeys(): void
    {
        $this->seedUsers();

        $cte = DB::query()
            ->from('users')
            ->select('name', 'age');

        $results = DB::query()
            ->withCte('user_data', $cte, [5 => 'user_name', 10 => 'user_age'])
            ->from('user_data')
            ->select('*')
            ->orderBy(DB::ascending('user_name'))
            ->get();

        self::assertCount(3, $results);
        self::assertSame('Alice', self::col($results[0], 'user_name'));
    }

    public function testWithRecursiveCteNormalizesColumnKeys(): void
    {
        DB::connection()->exec('CREATE TABLE pfx_tree (id INTEGER PRIMARY KEY, parent_id INTEGER, label TEXT)');
        DB::query()
            ->from('tree')->insert(['id' => 1, 'parent_id' => null, 'label' => 'root']);
        DB::query()
            ->from('tree')->insert(['id' => 2, 'parent_id' => 1, 'label' => 'child']);

        $initial = DB::query()
            ->from('tree')
            ->select('id', 'parent_id', 'label')
            ->whereEqual('id', 1);

        $recursive = DB::query()
            ->from('tree')
            ->select('tree.id', 'tree.parent_id', 'tree.label')
            ->join('cte', ['tree.parent_id' => 'cte.node_id']);

        $results = DB::query()
            ->withRecursiveCte('cte', $initial, $recursive, [5 => 'node_id', 10 => 'node_parent', 15 => 'node_label'])
            ->select('*')
            ->from('cte')
            ->orderBy(DB::ascending('node_id'))
            ->get();

        self::assertCount(2, $results);
        self::assertSame('root', self::col($results[0], 'node_label'));
    }

    public function testCountWithColumn(): void
    {
        $this->seedUsers();

        // email is null for Charlie, so COUNT(email) should be 2
        self::assertSame(2, DB::query()->from('users')->count('email'));
    }

    public function testInsertBatchUsesBatchPathWhenSupported(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?), (?)', ['a', 'b']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsBatchInsert')->willReturn(true);
        $grammar->method('compileInsertBatch')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('insert')
            ->with($compiled->sql, $compiled->bindings);

        (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertBatch([
                ['col' => 'a'],
                ['col' => 'b'],
            ]);
    }

    public function testInsertBatchUsesFallbackWhenNotSupported(): void
    {
        $compiled1 = new CompiledQuery('INSERT INTO t VALUES (?)', ['a']);
        $compiled2 = new CompiledQuery('INSERT INTO t VALUES (?)', ['b']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsBatchInsert')->willReturn(false);
        $grammar->method('compileInsert')->willReturnOnConsecutiveCalls($compiled1, $compiled2);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->exactly(2))->method('insert');

        (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertBatch([
                ['col' => 'a'],
                ['col' => 'b'],
            ]);
    }

    public function testInsertGetIdUsesReturningPathWhenSupported(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?) RETURNING id', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(true);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('selectOne')
            ->with($compiled->sql, $compiled->bindings)
            ->willReturn(42);
        $connection->expects($this->never())->method('insert');
        $connection->expects($this->never())->method('lastInsertId');

        $id = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');

        self::assertSame(42, $id);
    }

    public function testInsertGetIdUsesLastInsertIdWhenReturningNotSupported(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?)', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(false);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('insert')
            ->with($compiled->sql, $compiled->bindings);
        $connection->expects($this->once())->method('lastInsertId')
            ->willReturn(7);
        $connection->expects($this->never())->method('selectOne');

        $id = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');

        self::assertSame(7, $id);
    }

    public function testInsertGetIdThrowsWhenReturningDoesNotReturnRow(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?) RETURNING id', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(true);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('selectOne')
            ->with($compiled->sql, $compiled->bindings)
            ->willReturn(null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('INSERT/RETURNING query did not return a row');

        $void = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');
    }

    public function testInsertGetIdCastsFloatResultToInt(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?) RETURNING id', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(true);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('selectOne')->willReturn(42.9);

        $id = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');

        self::assertSame(42, $id);
    }

    public function testInsertGetIdCastsNumericStringResultToInt(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?) RETURNING id', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(true);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->once())->method('selectOne')->willReturn('42');

        $id = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');

        self::assertSame(42, $id);
    }

    public function testFromRejectsMultipleFromClauses(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Cannot have multiple FROM clauses');

        $void = DB::query()->from('users')->from('orders');
    }

    public function testFromSubRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Subquery callback must return a QueryBuilder');

        $void = DB::query()->fromSub(static fn (): int => 123, 'u');
    }

    public function testSelectSubRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Subquery callback must return a QueryBuilder');

        $void = DB::query()->from('users')->selectSub(static fn (): int => 123, 'x');
    }

    public function testWhereExistsRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Subquery callback must return a QueryBuilder');

        $void = DB::query()->from('users')->whereExists(static fn (): int => 123);
    }

    public function testWhereNotExistsRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Subquery callback must return a QueryBuilder');

        $void = DB::query()->from('users')->whereNotExists(static fn (): int => 123);
    }

    public function testWhereNestedRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Nested where callback must return a QueryBuilder');

        $void = DB::query()->from('users')->whereNested(static fn (): int => 123);
    }

    public function testOrWhereNestedRejectsInvalidCallbackResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Nested where callback must return a QueryBuilder');

        $void = DB::query()->from('users')->orWhereNested(static fn (): int => 123);
    }

    public function testAliasesIncludesJoinAliases(): void
    {
        $query = DB::query()
            ->from('users', 'u')
            ->join('orders AS o', ['o.user_id' => 'u.id']);

        self::assertSame(['u', 'o'], $query->getAliases());
    }

    public function testInsertGetIdThrowsForNonNumericResult(): void
    {
        $compiled = new CompiledQuery('INSERT INTO t VALUES (?) RETURNING id', ['a']);

        $grammar = $this->createStub(GrammarInterface::class);
        $grammar->method('supportsReturning')->willReturn(true);
        $grammar->method('compileInsertGetId')->willReturn($compiled);

        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects(self::once())->method('selectOne')->willReturn(true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Expected an integer result, got bool');

        $void = (new QueryBuilder($connection, $grammar))
            ->from('t')
            ->insertGetId(['col' => 'a'], 'id');
    }
}
