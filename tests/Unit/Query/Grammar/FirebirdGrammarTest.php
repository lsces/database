<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Grammar;

use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(FirebirdGrammar::class)]
class FirebirdGrammarTest extends AbstractTestCase
{
    protected GrammarInterface $grammar;

    public function setUp(): void
    {
        parent::setUp();

        $this->grammar = new FirebirdGrammar();
    }

    protected function createBuilder(): QueryBuilder
    {
        $connection = $this->createStub(ConnectionInterface::class);

        return new QueryBuilder($connection, $this->grammar);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::Firebird, $this->grammar->driver());
    }

    public function testSupportsBatchInsert(): void
    {
        self::assertFalse($this->grammar->supportsBatchInsert());
    }

    public function testSupportsReturning(): void
    {
        self::assertTrue($this->grammar->supportsReturning());
    }

    public function testWrapUsesDoubleQuotes(): void
    {
        self::assertSame('"users"', $this->grammar->wrapColumn('users'));
    }

    public function testGroupConcat(): void
    {
        self::assertSame("LIST(name, ',')", $this->grammar->compileGroupConcat('name'));
        self::assertSame("LIST(name, '''s')", $this->grammar->compileGroupConcat('name', "'s"));
    }

    public function testCompileLike(): void
    {
        // A bound ESCAPE parameter is cast, as Firebird would otherwise infer a BLOB type when the column is a BLOB.
        self::assertSame(
            '"name" LIKE ? ESCAPE CAST(? AS CHAR(1))',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            'LOWER("name") LIKE LOWER(?) ESCAPE CAST(? AS CHAR(1))',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileLikeWithLiteralEscape(): void
    {
        self::assertSame(
            '"name" LIKE ? ESCAPE \'\\\'',
            $this->grammar->compileLike('"name"', '?', "'\\'", CaseSensitivity::Sensitive),
        );
    }

    public function testCompileNotLike(): void
    {
        self::assertSame(
            '"name" NOT LIKE ? ESCAPE CAST(? AS CHAR(1))',
            $this->grammar->compileNotLike('"name"', '?', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            'LOWER("name") NOT LIKE LOWER(?) ESCAPE CAST(? AS CHAR(1))',
            $this->grammar->compileNotLike('"name"', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileRegex(): void
    {
        self::assertSame(
            '"name" SIMILAR TO (\'%\' || ? || \'%\')',
            $this->grammar->compileRegex('"name"', '?', CaseSensitivity::Sensitive),
        );
        self::assertSame(
            'LOWER("name") SIMILAR TO (\'%\' || LOWER(?) || \'%\')',
            $this->grammar->compileRegex('"name"', '?', CaseSensitivity::Insensitive),
        );
    }


    public function testSimpleSelect(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users"', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithColumns(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('name', 'email');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "name", "email" FROM "users"',
            $compiled->sql,
        );
    }

    public function testSelectDistinct(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->distinct();

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT DISTINCT "name" FROM "users"',
            $compiled->sql,
        );
    }

    public function testSelectWithWhere(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereEqual('id', 1);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "id" = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testSelectWithMultipleWheres(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereEqual('active', 1)
            ->whereGreaterThan('age', 18);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "active" = ? AND "age" > ?',
            $compiled->sql,
        );
        self::assertSame([1, 18], $compiled->bindings);
    }

    public function testSelectWithOrWhere(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereEqual('role', 'admin')
            ->orWhereEqual('role', 'moderator');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "role" = ? OR "role" = ?',
            $compiled->sql,
        );
        self::assertSame(['admin', 'moderator'], $compiled->bindings);
    }

    public function testSelectWithWhereIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereIn('id', [1, 2, 3]);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "id" IN (?, ?, ?)',
            $compiled->sql,
        );
        self::assertSame([1, 2, 3], $compiled->bindings);
    }

    public function testSelectWithWhereNotIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNotIn('id', [4, 5]);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "id" NOT IN (?, ?)',
            $compiled->sql,
        );
        self::assertSame([4, 5], $compiled->bindings);
    }

    public function testSelectWithEmptyWhereIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereIn('id', []);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" WHERE 0 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithEmptyWhereNotIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNotIn('id', []);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" WHERE 1 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithWhereNull(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNull('deleted_at');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "deleted_at" IS NULL',
            $compiled->sql,
        );
    }

    public function testSelectWithWhereNotNull(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNotNull('email');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "email" IS NOT NULL',
            $compiled->sql,
        );
    }

    public function testSelectWithWhereBetween(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereBetween('age', 18, 65);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "age" BETWEEN ? AND ?',
            $compiled->sql,
        );
        self::assertSame([18, 65], $compiled->bindings);
    }

    public function testSelectWithWhereExists(): void
    {
        $sub = $this->createBuilder()
            ->from('orders')
            ->select('1')
            ->whereRaw('"orders"."user_id" = "users"."id"');

        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereExists($sub);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE EXISTS'
            . ' (SELECT "1" FROM "orders" WHERE "orders"."user_id" = "users"."id")',
            $compiled->sql,
        );
    }

    public function testNestedWhere(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereEqual('active', 1)
            ->whereNested(static function (QueryBuilder $query): QueryBuilder {
                return $query->whereGreaterThan('age', 18)
                    ->orWhereEqual('role', 'admin');
            });

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" WHERE "active" = ?'
            . ' AND ("age" > ? OR "role" = ?)',
            $compiled->sql,
        );
        self::assertSame([1, 18, 'admin'], $compiled->bindings);
    }

    public function testInnerJoin(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->join('orders', ['orders.user_id' => 'users.id']);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" INNER JOIN "orders"'
            . ' ON "orders"."user_id" = "users"."id"',
            $compiled->sql,
        );
    }

    public function testMultiColumnJoin(): void
    {
        $builder = $this->createBuilder()
            ->from('individuals')->select('*')
            ->join('names', ['n_file' => 'i_file', 'n_id' => 'i_id']);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "individuals" INNER JOIN "names"'
            . ' ON "n_file" = "i_file" AND "n_id" = "i_id"',
            $compiled->sql,
        );
    }

    public function testLeftJoin(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->leftJoin('profiles', ['profiles.user_id' => 'users.id']);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" LEFT JOIN "profiles"'
            . ' ON "profiles"."user_id" = "users"."id"',
            $compiled->sql,
        );
    }

    public function testJoinWithValueCondition(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->leftJoin('user_setting AS us', [
                'us.user_id' => 'users.id',
                'us.setting_name' => new Value('language'),
            ]);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" LEFT JOIN "user_setting" AS "us"'
            . ' ON "us"."user_id" = "users"."id" AND "us"."setting_name" = ?',
            $compiled->sql,
        );
        self::assertSame(['language'], $compiled->bindings);
    }

    public function testCrossJoin(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->crossJoin('roles');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" CROSS JOIN "roles"',
            $compiled->sql,
        );
    }

    public function testGroupBy(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "user_id" FROM "orders" GROUP BY "user_id"',
            $compiled->sql,
        );
    }

    public function testHaving(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingGreaterThan('total', 100);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "user_id" FROM "orders"'
            . ' GROUP BY "user_id" HAVING "total" > ?',
            $compiled->sql,
        );
        self::assertSame([100], $compiled->bindings);
    }

    public function testOrderBy(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('name'));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" ORDER BY "name" ASC',
            $compiled->sql,
        );
    }

    public function testOrderByDesc(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::descending('created_at'));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" ORDER BY "created_at" DESC',
            $compiled->sql,
        );
    }

    public function testLimit(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" ORDER BY "id" ASC ROWS ? TO ?', $compiled->sql);
        self::assertSame([1, 10], $compiled->bindings);
    }

    public function testLimitAndOffset(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->limit(10)
            ->offset(20);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" ORDER BY "id" ASC ROWS ? TO ?', $compiled->sql);
        self::assertSame([21, 30], $compiled->bindings);
    }

    public function testLimitOnly(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->limit(5);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" ORDER BY "id" ASC ROWS ? TO ?', $compiled->sql);
        self::assertSame([1, 5], $compiled->bindings);
    }

    public function testOffsetOnly(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->offset(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" ORDER BY "id" ASC ROWS ? TO 2147483647', $compiled->sql);
        self::assertSame([11], $compiled->bindings);
    }

    public function testZeroOffsetWithoutLimitOrOrderBy(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->offset(0);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users"', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testLimitWithoutOrderBy(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" ROWS ? TO ?', $compiled->sql);
        self::assertSame([1, 10], $compiled->bindings);
    }

    public function testOffsetWithoutOrderByThrows(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->offset(5);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('OFFSET requires ORDER BY');

        $this->grammar->compileSelect($builder);
    }

    public function testUnion(): void
    {
        $second = $this->createBuilder()
            ->from('admins')
            ->select('name');

        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->union($second);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "name" FROM "users"'
            . ' UNION SELECT "name" FROM "admins"',
            $compiled->sql,
        );
    }

    public function testUnionWithOrderByAndLimit(): void
    {
        $second = $this->createBuilder()
            ->from('admins')
            ->select('name');

        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->union($second)
            ->orderBy(DB::descending('name'))
            ->limit(2);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "name" FROM "users"'
            . ' UNION SELECT "name" FROM "admins"'
            . ' ORDER BY 1 DESC ROWS ? TO ?',
            $compiled->sql,
        );
        self::assertSame([1, 2], $compiled->bindings);
    }

    public function testUnionWithOrdinalOrder(): void
    {
        $second = $this->createBuilder()->from('admins')->select('id', 'name');
        $builder = $this->createBuilder()
            ->from('users')
            ->select('id', 'name')
            ->union($second)
            ->orderBy(DB::descending(DB::ordinal(2)));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "id", "name" FROM "users"'
            . ' UNION SELECT "id", "name" FROM "admins" ORDER BY 2 DESC',
            $compiled->sql,
        );
        self::assertSame([], $compiled->bindings);
    }

    public function testUnionWithMultipleOrders(): void
    {
        $second = $this->createBuilder()->from('admins')->select('id', 'name');
        $builder = $this->createBuilder()
            ->from('users')
            ->select('id', 'name')
            ->union($second)
            ->orderBy(DB::descending('name'), DB::ascending(DB::ordinal(1)));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "id", "name" FROM "users"'
            . ' UNION SELECT "id", "name" FROM "admins" ORDER BY 2 DESC, 1 ASC',
            $compiled->sql,
        );
        self::assertSame([], $compiled->bindings);
    }

    public function testInsert(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsert($builder, ['name' => 'John', 'email' => 'john@example.com']);

        self::assertSame(
            'INSERT INTO "users" ("name", "email") VALUES (?, ?)',
            $compiled->sql,
        );
        self::assertSame(['John', 'john@example.com'], $compiled->bindings);
    }

    public function testInsertBatch(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertBatch($builder, [
            ['name' => 'John', 'email' => 'john@example.com'],
            ['name' => 'Jane', 'email' => 'jane@example.com'],
        ]);

        self::assertSame(
            'INSERT INTO "users" ("name", "email") VALUES (?, ?), (?, ?)',
            $compiled->sql,
        );
        self::assertSame(['John', 'john@example.com', 'Jane', 'jane@example.com'], $compiled->bindings);
    }

    public function testInsertGetId(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, ['name' => 'John'], 'id');

        self::assertSame(
            'INSERT INTO "users" ("name") VALUES (?) RETURNING "id"',
            $compiled->sql,
        );
        self::assertSame(['John'], $compiled->bindings);
    }

    public function testUpdate(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->whereEqual('id', 1);

        $compiled = $this->grammar->compileUpdate($builder, ['name' => 'Jane']);

        self::assertSame(
            'UPDATE "users" SET "name" = ? WHERE "id" = ?',
            $compiled->sql,
        );
        self::assertSame(['Jane', 1], $compiled->bindings);
    }

    public function testDelete(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->whereEqual('id', 1);

        $compiled = $this->grammar->compileDelete($builder);

        self::assertSame(
            'DELETE FROM "users" WHERE "id" = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testDeleteWithLimit(): void
    {
        $builder  = $this->createBuilder()->from('users')->whereEqual('active', 0)->limit(2);
        $compiled = $this->grammar->compileDelete($builder);

        self::assertSame('DELETE FROM "users" WHERE "active" = ? ROWS ?', $compiled->sql);
        self::assertSame([0, 2], $compiled->bindings);
    }

    public function testInsertOrUpdate(): void
    {
        $builder  = $this->createBuilder()->from('settings');
        $compiled = $this->grammar->compileInsertOrUpdate(
            $builder,
            ['key' => 'theme'],
            ['value' => 'dark'],
            ['value' => 'dark'],
        );

        self::assertSame(
            'MERGE INTO "settings" USING RDB$DATABASE ON "settings"."key" = ?'
            . ' WHEN MATCHED THEN UPDATE SET "value" = ?'
            . ' WHEN NOT MATCHED THEN INSERT ("key", "value") VALUES (?, ?)',
            $compiled->sql,
        );
        self::assertSame(['theme', 'dark', 'theme', 'dark'], $compiled->bindings);
    }

    public function testCompileExists(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->whereEqual('active', 1);

        $compiled = $this->grammar->compileExists($builder);

        self::assertSame(
            'SELECT CASE WHEN EXISTS (SELECT * FROM "users" WHERE "active" = ?) THEN 1 ELSE 0 END FROM RDB$DATABASE',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testWithCte(): void
    {
        $cteQuery = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 100);

        $builder = $this->createBuilder()
            ->withCte('big_spenders', $cteQuery)
            ->from('big_spenders')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'WITH "big_spenders" AS (SELECT "user_id" FROM "orders"'
            . ' WHERE "total" > ?) SELECT * FROM "big_spenders"',
            $compiled->sql,
        );
        self::assertSame([100], $compiled->bindings);
    }

    public function testWithRecursiveCte(): void
    {
        $initial = $this->createBuilder()
            ->from('categories')
            ->select('id', 'name', 'parent_id')
            ->whereEqual('id', 1);

        $recursive = $this->createBuilder()
            ->from('categories')
            ->select('categories.id', 'categories.name', 'categories.parent_id')
            ->join('tree', ['categories.parent_id' => "tree.id"]);

        $builder = $this->createBuilder()
            ->withRecursiveCte('tree', $initial, $recursive)
            ->select('*')
            ->from('tree');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringStartsWith('WITH RECURSIVE "tree" AS (', $compiled->sql);
        self::assertStringContainsString('UNION ALL', $compiled->sql);
    }

    public function testCount(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->whereEqual('active', 1);

        $compiled = $this->grammar->compileCount($builder, '*');

        self::assertSame(
            'SELECT COUNT(*) FROM "users" WHERE "active" = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testCompileLimitReturnsEmptyString(): void
    {
        $builder  = $this->createBuilder()->from('users')->select('*')->limit(10);
        $bindings = [];

        self::assertSame('', $this->grammar->compileLimit($builder, $bindings));
        self::assertSame([], $bindings);
    }

    public function testCompileOffsetReturnsEmptyString(): void
    {
        $builder  = $this->createBuilder()->from('users')->select('*')->offset(5);
        $bindings = [];

        self::assertSame('', $this->grammar->compileOffset($builder, $bindings));
        self::assertSame([], $bindings);
    }

    public function testBareParametersInTheSelectListAreTyped(): void
    {
        $builder = $this->createBuilder()
            ->select('id', DB::alias(DB::value(0), 'depth'), DB::alias(DB::value('INDI'), 'type'), DB::value(1.5))
            ->from('t');

        self::assertSame(
            'SELECT "id", CAST(? AS BIGINT) AS "depth", CAST(? AS VARCHAR(4) CHARACTER SET UTF8) AS "type", CAST(? AS DOUBLE PRECISION) FROM "t"',
            $this->grammar->compileSelect($builder)->sql,
        );
    }

    public function testUnionOrderByAliasedColumns(): void
    {
        $first  = $this->createBuilder()->select('i_id AS xref', DB::alias(DB::value('INDI'), 'type'))->from('a');
        $second = $this->createBuilder()->select('f_id AS xref', DB::alias(DB::value('FAM'), 'type'))->from('b');

        $compiled = $this->grammar->compileSelect(
            $first->unionAll($second)->orderBy(DB::ascending('xref'), DB::ascending('type')),
        );

        self::assertSame(
            'SELECT "i_id" AS "xref", CAST(? AS VARCHAR(4) CHARACTER SET UTF8) AS "type" FROM "a"'
            . ' UNION ALL SELECT "f_id" AS "xref", CAST(? AS VARCHAR(3) CHARACTER SET UTF8) AS "type" FROM "b" ORDER BY 1 ASC, 2 ASC',
            $compiled->sql,
        );
    }

    public function testConcatUsesTheConcatenationOperator(): void
    {
        $expression = DB::concat(DB::column('a'), DB::value(' '), DB::column('b'));

        self::assertSame('("a" || ? || "b")', $expression->compile($this->grammar));
        self::assertSame([' '], $expression->getBindings());
    }

    public function testGreatestAndLeastUseMaxvalueAndMinvalue(): void
    {
        self::assertSame('MAXVALUE("a", "b")', DB::greatest(DB::column('a'), DB::column('b'))->compile($this->grammar));
        self::assertSame('MINVALUE("a", ?)', DB::least(DB::column('a'), DB::value(2))->compile($this->grammar));
    }
}
