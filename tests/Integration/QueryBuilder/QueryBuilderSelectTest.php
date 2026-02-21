<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

use function in_array;

use const PHP_VERSION_ID;

#[CoversNothing]
class QueryBuilderSelectTest extends AbstractIntegrationTestCase
{
    public function testSelectAll(): void
    {
        $rows = DB::query(table: 'employees')->select('*')->get();

        $this->assertCount(26, $rows);
    }

    public function testLimitWithoutOrderBy(): void
    {
        $query = DB::query(table: 'employees')->whereEqual(column: 'id', value: 1);

        $this->assertSame('Alice', $query->value('name'));
        $this->assertSame('Alice', $query->select('name')->first()?->name);

        $rows = $query->select('name')->limit(1)->offset(0)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Alice', $rows[0]->name);
    }

    public function testCount(): void
    {
        $count = DB::query(table: 'employees')->count();

        $this->assertSame(26, $count);
    }

    public function testColumnsValuesHaveCorrectType(): void
    {
        $row = DB::query(table: 'employees')
            ->whereEqual(column: 'id', value: 2)
            ->select('name', 'department_id', 'end_date', 'salary')
            ->orderBy(DB::ascending('id'))
            ->first();

        $this->assertIsObject($row);

        $this->assertSame('Bob', $row->name);
        $this->assertSame(1, $row->department_id);
        $this->assertNull($row->end_date);
        if (DB::connection()->driver() === Driver::Firebird) {
            // Firebird returns FLOAT/DOUBLE PRECISION columns as strings.
            // See the comments in the source code!
            // https://github.com/php/php-src/blob/php-8.5.9/ext/pdo_firebird/firebird_statement.c#L534-L541
            $this->assertSame('180000', $row->salary);
            $this->markTestSkipped('Known issue in ext-firebird');
        } elseif (DB::connection()->driver() === Driver::PostgreSQL && PHP_VERSION_ID < 80400) {
            // Postgres returns FLOAT/DOUBLE PRECISION columns as strings for PHP < 8.4
            // See https://www.php.net/manual/en/migration84.other-changes.php
            $this->assertSame('180000', $row->salary);
            $this->markTestSkipped('Known issue in ext-postgresql for PHP 8.3');
        } else {
            $this->assertSame(180000.0, $row->salary);
        }
    }

    public function testExistQueryReturnsBoolean(): void
    {
        $exists = DB::query(table: 'employees')->select('*')
            ->whereEqual(column: 'id', value: 2)
            ->exists();

        $this->assertTrue($exists);

        $exists = DB::query(table: 'employees')->select('*')
            ->whereEqual(column: 'id', value: 200)
            ->exists();

        $this->assertFalse($exists);
    }

    public function testCanReturnRowAsCustomClass(): void
    {
        $class = new class {
            public string $name;
            public int $department_id;
            public string|null $end_date;
            public float $salary;
        };

        $row = DB::query(table: 'employees')
            ->whereEqual(column: 'id', value: 2)
            ->select('name', 'department_id', 'end_date', 'salary')
            ->orderBy(DB::ascending('id'))
            ->first($class::class);

        $this->assertInstanceOf($class::class, $row);

        $this->assertSame('Bob', $row->name);
        $this->assertSame(1, $row->department_id);
        $this->assertNull($row->end_date);
        $this->assertSame(180000.0, $row->salary);
    }

    public function testCanReturnRowsAsCustomClass(): void
    {
        $class = new class {
            public string $name;
            public int $department_id;
            public string|null $end_date;
            public float $salary;
        };

        $rows = DB::query(table: 'employees')
            ->whereEqual(column: 'id', value: 2)
            ->select('name', 'department_id', 'end_date', 'salary')
            ->get($class::class);

        foreach ($rows as $row) {
            $this->assertInstanceOf($class::class, $row);
        }
    }

    public function testWhereRaw(): void
    {
        $bonus = DB::wrapColumn('bonus');

        $null = DB::query(table: 'employees')
            ->whereRaw(sql: $bonus . ' IS NULL')
            ->count();

        $this->assertSame(8, $null);
    }

    public function testWhereNull(): void
    {
        $null = DB::query(table: 'employees')
            ->whereNull(column: 'bonus')
            ->count();

        $this->assertSame(8, $null);

        $not_null = DB::query(table: 'employees')
            ->whereNotNull(column: 'bonus')
            ->count();

        $this->assertSame(18, $not_null);
    }

    public function testWhereIn(): void
    {
        $in = DB::query(table: 'employees')
            ->whereIn(column: 'id', values: [1, 2, 3])
            ->count();

        $this->assertSame(3, $in);

        $not_in = DB::query(table: 'employees')
            ->whereNotIn(column: 'id', values: [1, 2, 3])
            ->count();

        $this->assertSame(23, $not_in);
    }

    public function testWhereEqual(): void
    {
        $equal = DB::query(table: 'employees')
            ->whereEqual(column: 'salary', value: 95000.0)
            ->count();

        $this->assertSame(3, $equal);

        $not_equal = DB::query(table: 'employees')
            ->whereNotEqual(column: 'salary', value: 95000.0)
            ->count();

        $this->assertSame(23, $not_equal);
    }

    public function testWhereBetween(): void
    {
        $between = DB::query(table: 'employees')
            ->whereBetween(column: 'salary', lower: 100000.0, upper: 150000.0)
            ->count();

        $this->assertSame(9, $between);

        $not_between = DB::query(table: 'employees')
            ->whereNotBetween(column: 'salary', lower: 100000.0, upper: 150000.0)
            ->count();

        $this->assertSame(17, $not_between);
    }

    public function testMultipleWhereClauses(): void
    {
        $count = DB::query(table: 'employees')
            ->whereEqual(column: 'department_id', value: 1)
            ->whereGreaterThanOrEqual(column: 'salary', value: 120000.0)
            ->whereLessThan(column: 'salary', value: 140000.0)
            ->count();

        $this->assertSame(3, $count);
    }

    public function testNestedAndOrWhereClauses(): void
    {
        $count = DB::query(table: 'employees')
            ->whereEqual(column: 'department_id', value: 1)
            ->whereNested(callback: static function (QueryBuilder $query): QueryBuilder {
                return $query
                    ->whereGreaterThanOrEqual(column: 'salary', value: 140000.0)
                    ->orWhereEqual(column: 'salary', value: 120000.0);
            })
            ->count();

        $this->assertSame(5, $count);

        $count = DB::query(table: 'employees')
            ->whereEqual(column: 'department_id', value: 1)
            ->whereNested(callback: static function (QueryBuilder $query): QueryBuilder {
                return $query
                    ->whereGreaterThan(column: 'salary', value: 130000.0)
                    ->orWhereEqual(column: 'name', value: 'Fiona');
            })
            ->count();

        $this->assertSame(3, $count);
    }

    public function testGroupByAndHaving(): void
    {
        $bonus = DB::wrapColumn('id');
        $rows  = DB::query(table: 'employees')
            ->select('department_id')
            ->groupBy('department_id')
            ->havingRaw(sql: 'COUNT(' . $bonus . ') >= 3')
            ->orderBy(DB::ascending('department_id'))
            ->get();

        $this->assertCount(6, $rows);
        $this->assertSame(1, $rows[0]->department_id);
        $this->assertSame(2, $rows[1]->department_id);
        $this->assertSame(6, $rows[5]->department_id);
    }

    public function testOrderByAndLimit(): void
    {
        $rows = DB::query(table: 'employees')
            ->select('*')
            ->orderBy(DB::descending('salary'))
            ->limit(3)
            ->get();

        $this->assertCount(3, $rows);
        $this->assertSame('Alice', $rows[0]->name);
    }

    public function testOffsetAndLimit(): void
    {
        $rows = DB::query(table: 'employees')
            ->select('name')
            ->orderBy(DB::ascending('id'))
            ->limit(3)
            ->offset(2)
            ->get();

        $this->assertCount(3, $rows);
        $this->assertSame('Charlie', $rows[0]->name);
        $this->assertSame('Diana', $rows[1]->name);
        $this->assertSame('Edward', $rows[2]->name);
    }

    public function testDistinct(): void
    {
        $count = DB::query(table: 'employees')
            ->select('department_id')
            ->distinct()
            ->get();

        $this->assertCount(8, $count);
    }

    public function testAggregates(): void
    {
        $count = DB::query(table: 'employees')->count();

        $this->assertSame(26, $count);
    }

    public function testValueReturnsSingleColumn(): void
    {
        $name = DB::query(table: 'employees')
            ->whereEqual(column: 'id', value: 1)
            ->orderBy(DB::ascending('id'))
            ->value('name');

        $this->assertSame('Alice', $name);
    }

    public function testPluck(): void
    {
        $names = DB::query(table: 'employees')
            ->whereIn(column: 'id', values: [1, 2, 3])
            ->orderBy(DB::ascending('id'))
            ->pluck('name');

        $this->assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testPluckWithKey(): void
    {
        $names = DB::query(table: 'employees')
            ->whereIn(column: 'id', values: [1, 2, 3])
            ->orderBy(DB::ascending('id'))
            ->pluck(column: 'name', key: 'id');

        $this->assertSame([1 => 'Alice', 2 => 'Bob', 3 => 'Charlie'], $names);
    }

    public function testJoin(): void
    {
        $rows = DB::query(table: 'employees')
            ->join(table: 'departments', conditions: ['employees.department_id' => 'departments.id'])
            ->select('employees.name', 'departments.name')
            ->whereEqual(column: 'employees.id', value: 1)
            ->get();

        $this->assertCount(1, $rows);
    }

    public function testLeftJoin(): void
    {
        $rows = DB::query(table: 'departments')
            ->leftJoin(table: 'employees', conditions: ['departments.id' => 'employees.department_id'])
            ->select('departments.name')
            ->distinct()
            ->get();

        $this->assertCount(9, $rows);
    }

    public function testWhereExists(): void
    {
        $count = DB::query(table: 'departments')
            ->whereExists(query: function (QueryBuilder $sub): QueryBuilder {
                $col1 = DB::wrapColumn('employees.department_id');
                $col2 = DB::wrapColumn('departments.id');

                return $sub->from('employees')->select('*')
                    ->whereRaw(sql: $col1 . ' = ' . $col2);
            })
            ->count();

        $this->assertSame(8, $count);
    }

    public function testWhereNotExists(): void
    {
        $count = DB::query(table: 'departments')
            ->whereNotExists(query: function (QueryBuilder $sub): QueryBuilder {
                $col1 = DB::wrapColumn('employees.department_id');
                $col2 = DB::wrapColumn('departments.id');

                return $sub->from('employees')->select('*')
                    ->whereRaw(sql: $col1 . ' = ' . $col2);
            })
            ->count();

        $this->assertSame(1, $count);
    }

    public function testWhereInSubquery(): void
    {
        $sub = DB::query(table: 'departments')
            ->select('id')
            ->whereLike(column: 'name', value: 'E%');

        $count = DB::query(table: 'employees')
            ->whereInSubquery(column: 'department_id', query: $sub)
            ->count();

        $this->assertSame(5, $count);
    }

    public function testWhereLike(): void
    {
        $count = DB::query(table: 'employees')
            ->whereLike(column: 'name', value: 'A%')
            ->count();

        $this->assertSame(1, $count);
    }

    public function testWhereLikeIsCaseSensitive(): void
    {
        // Names are stored proper-cased (e.g. "Alice"), so a lower-case pattern
        // must not match when LIKE is case-sensitive on every engine.
        $count = DB::query(table: 'employees')
            ->whereLike(column: 'name', value: 'a%')
            ->count();

        $this->assertSame(0, $count);
    }

    public function testWhereILikeIsCaseInsensitive(): void
    {
        $count = DB::query(table: 'employees')
            ->whereILike(column: 'name', value: 'a%')
            ->count();

        $this->assertSame(1, $count);
    }

    public function testWhereGreaterAndLessThan(): void
    {
        $count = DB::query(table: 'employees')
            ->whereGreaterThan(column: 'salary', value: 100000.0)
            ->whereLessThanOrEqual(column: 'salary', value: 130000.0)
            ->count();

        $this->assertSame(6, $count);
    }

    public function testOrWhere(): void
    {
        $count = DB::query(table: 'employees')
            ->whereEqual(column: 'salary', value: 250000.0)
            ->orWhereEqual(column: 'salary', value: 55000.0)
            ->count();

        $this->assertSame(2, $count);
    }

    public function testCursor(): void
    {
        $names = [];

        $cursor = DB::query(table: 'employees')->select('name')->orderBy(DB::ascending('id'))->limit(3)->cursor();
        foreach ($cursor as $row) {
            $names[] = $row->name;
        }

        $this->assertSame(['Alice', 'Bob', 'Charlie'], $names);
    }

    public function testDoesntExist(): void
    {
        $doesntExist = DB::query(table: 'employees')->select('*')
            ->whereEqual(column: 'id', value: 999)
            ->doesntExist();

        $this->assertTrue($doesntExist);

        $doesntExist = DB::query(table: 'employees')->select('*')
            ->whereEqual(column: 'id', value: 1)
            ->doesntExist();

        $this->assertFalse($doesntExist);
    }

    public function testFirstReturnsNullWhenNoRows(): void
    {
        $row = DB::query(table: 'employees')->select('*')
            ->whereEqual(column: 'id', value: 999)
            ->orderBy(DB::ascending('id'))
            ->first();

        $this->assertNull($row);
    }
}
