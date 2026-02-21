<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Grammar;

use Fisharebest\Database\DB;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\Clauses\CommonTableExpression;
use Fisharebest\Database\Query\Clauses\JoinClause;
use Fisharebest\Database\Query\Compilable;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\JoinType;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\Value;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use stdClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(SqliteGrammar::class)]
class SqliteGrammarTest extends AbstractTestCase
{
    protected GrammarInterface $grammar;

    public function setUp(): void
    {
        parent::setUp();

        $this->grammar = new SqliteGrammar();
    }

    protected function createBuilder(): QueryBuilder
    {
        $connection = $this->createStub(ConnectionInterface::class);

        return new QueryBuilder($connection, $this->grammar);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::SQLite, $this->grammar->driver());
    }

    public function testSupportsBatchInsert(): void
    {
        self::assertTrue($this->grammar->supportsBatchInsert());
    }

    public function testSupportsReturning(): void
    {
        self::assertTrue($this->grammar->supportsReturning());
    }

    public function testWrapUsesDoubleQuotes(): void
    {
        self::assertSame('"users"', $this->grammar->wrapColumn('users'));
    }

    public function testWrapColumnWithTablePrefix(): void
    {
        $grammar = new SqliteGrammar('pfx_');

        self::assertSame('"pfx_users"."name"', $grammar->wrapColumn('users.name'));
    }

    public function testWrapColumnWithTablePrefixAndAlias(): void
    {
        $grammar = new SqliteGrammar('pfx_');

        self::assertSame('"pfx_users"."name" AS "n"', $grammar->wrapColumn('users.name AS n'));
    }

    public function testWrapColumnWithTablePrefixAndWildcard(): void
    {
        $grammar = new SqliteGrammar('pfx_');

        self::assertSame('"pfx_users".*', $grammar->wrapColumn('users.*'));
    }

    public function testGroupConcat(): void
    {
        self::assertSame("GROUP_CONCAT(name, ',')", $this->grammar->compileGroupConcat('name'));
        self::assertSame("GROUP_CONCAT(name, '; ')", $this->grammar->compileGroupConcat('name', '; '));
        self::assertSame("GROUP_CONCAT(name, '''s')", $this->grammar->compileGroupConcat('name', "'s"));
    }

    public function testCompileLike(): void
    {
        // SQLite LIKE is forced case-sensitive via PRAGMA
        self::assertSame(
            '"name" LIKE ? ESCAPE ?',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            'LOWER("name") LIKE LOWER(?) ESCAPE ?',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileRegex(): void
    {
        self::assertSame(
            "REGEXP(`title`, ?)",
            $this->grammar->compileRegex('`title`', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            "REGEXP(`name`, CONCAT('(?i)', ?))",
            $this->grammar->compileRegex('`name`', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testUpdateWithExpressionsAndLiteralValues(): void
    {
        $builder = $this->createBuilder()->from('users')->whereEqual('id', 7);

        $compiled = $this->grammar->compileUpdate($builder, [
            'name' => 'Updated',
            'age' => new RawExpression('"age" + ?', [1]),
            'email' => new RawExpression('COALESCE(?, ?)', ['first', 'second']),
            'active' => null,
        ]);

        self::assertSame(
            'UPDATE "users" SET "name" = ?, "age" = "age" + ?, "email" = COALESCE(?, ?), "active" = ? WHERE "id" = ?',
            $compiled->sql,
        );
        self::assertSame(['Updated', 1, 'first', 'second', null, 7], $compiled->bindings);
    }

    public function testUpdateWithFunctionExpression(): void
    {
        $builder = $this->createBuilder()->from('users');
        $compiled = $this->grammar->compileUpdate($builder, [
            'age' => new FunctionExpression('COALESCE(%s, %s)', ['age', new RawExpression('?', [0])]),
        ]);

        self::assertSame('UPDATE "users" SET "age" = COALESCE("age", ?)', $compiled->sql);
        self::assertSame([0], $compiled->bindings);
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

        self::assertSame(
            'SELECT * FROM "users" ORDER BY "id" ASC LIMIT ?',
            $compiled->sql,
        );
        self::assertSame([10], $compiled->bindings);
    }

    public function testLimitAndOffset(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->limit(10)
            ->offset(20);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users" ORDER BY "id" ASC LIMIT ? OFFSET ?',
            $compiled->sql,
        );
        self::assertSame([10, 20], $compiled->bindings);
    }

    public function testLimitWithoutOrderBy(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users" LIMIT ?', $compiled->sql);
        self::assertSame([10], $compiled->bindings);
    }

    public function testZeroOffsetWithoutLimitOrOrderBy(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->offset(0);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users"', $compiled->sql);
        self::assertSame([], $compiled->bindings);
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

    public function testUnionWithOrderByAndLimitAppliesToWholeResult(): void
    {
        $second = $this->createBuilder()
            ->from('admins')
            ->select('name');

        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->union($second)
            ->orderBy(DB::ascending('name'))
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT "name" FROM "users"'
            . ' UNION SELECT "name" FROM "admins"'
            . ' ORDER BY "name" ASC'
            . ' LIMIT ?',
            $compiled->sql,
        );
        self::assertSame([10], $compiled->bindings);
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

    public function testInsertWithExpressions(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsert($builder, [
            'name'  => QueryBuilder::raw('UPPER(?)', ['john']),
            'email' => 'john@example.com',
            'age'   => QueryBuilder::raw('? + ?', [20, 1]),
        ]);

        self::assertSame(
            'INSERT INTO "users" ("name", "email", "age") VALUES (UPPER(?), ?, ? + ?)',
            $compiled->sql,
        );
        self::assertSame(['john', 'john@example.com', 20, 1], $compiled->bindings);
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

    public function testInsertBatchWithExpressions(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertBatch($builder, [
            ['name' => QueryBuilder::raw('UPPER(?)', ['john']), 'email' => 'john@example.com'],
            ['name' => 'Jane', 'email' => QueryBuilder::raw('LOWER(?)', ['JANE@EXAMPLE.COM'])],
            ['name' => 'Anonymous', 'email' => QueryBuilder::raw('NULL')],
        ]);

        self::assertSame(
            'INSERT INTO "users" ("name", "email") VALUES (UPPER(?), ?), (?, LOWER(?)), (?, NULL)',
            $compiled->sql,
        );
        self::assertSame(['john', 'john@example.com', 'Jane', 'JANE@EXAMPLE.COM', 'Anonymous'], $compiled->bindings);
    }

    public function testInsertFromSelectUsesPrefixAndPreservesBindings(): void
    {
        $grammar = new SqliteGrammar('pfx_');
        $target  = $this->createBuilder()->from('settings');
        $select  = $this->createBuilder()->from('users')
            ->select(QueryBuilder::raw('?', ['archived']), 'name')
            ->whereGreaterThan('age', 30);

        $compiled = $grammar->compileInsertFrom($target, ['key', 'value'], $select);

        self::assertSame(
            'INSERT INTO "pfx_settings" ("key", "value") '
            . 'SELECT ?, "name" FROM "pfx_users" WHERE "age" > ?',
            $compiled->sql,
        );
        self::assertSame(['archived', 30], $compiled->bindings);
    }

    public function testInsertFromSelectRequiresColumns(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('INSERT FROM SELECT requires target columns');

        $void = $this->grammar->compileInsertFrom(
            $this->createBuilder()->from('users'),
            [],
            $this->createBuilder()->from('users')->select('name'),
        );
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

        self::assertSame(
            'DELETE FROM "users" WHERE rowid IN (SELECT rowid FROM "users" WHERE "active" = ? LIMIT ?)',
            $compiled->sql,
        );
        self::assertSame([0, 2], $compiled->bindings);
    }

    public function testDeleteWithLimitAndNoWhere(): void
    {
        $compiled = $this->grammar->compileDelete($this->createBuilder()->from('users')->limit(1));

        self::assertSame('DELETE FROM "users" WHERE rowid IN (SELECT rowid FROM "users" LIMIT ?)', $compiled->sql);
        self::assertSame([1], $compiled->bindings);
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
            'INSERT INTO "settings" ("key", "value") VALUES (?, ?)'
            . ' ON CONFLICT ("key") DO UPDATE SET "value" = ?',
            $compiled->sql,
        );
        self::assertSame(['theme', 'dark', 'dark'], $compiled->bindings);
    }

    public function testCompileExists(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->whereEqual('active', 1);

        $compiled = $this->grammar->compileExists($builder);

        self::assertSame(
            'SELECT EXISTS (SELECT * FROM "users" WHERE "active" = ?)',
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
            ->join('tree', ['categories.parent_id' => 'tree.id']);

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

    public function testCompileConcat(): void
    {
        $result = $this->grammar->compileConcat(['"a"', '"b"', '"c"']);

        self::assertSame('("a" || "b" || "c")', $result);
    }

    public function testCompileLimit(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->limit(5);

        $bindings = [];
        $result = $this->grammar->compileLimit($builder, $bindings);

        self::assertSame('LIMIT ?', $result);
        self::assertSame([5], $bindings);
    }

    public function testCompileLimitReturnsEmptyWhenNull(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $bindings = [];
        $result = $this->grammar->compileLimit($builder, $bindings);

        self::assertSame('', $result);
        self::assertSame([], $bindings);
    }

    public function testCompileOffset(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->offset(10);

        $bindings = [];
        $result = $this->grammar->compileOffset($builder, $bindings);

        self::assertSame('OFFSET ?', $result);
        self::assertSame([10], $bindings);
    }

    public function testCompileOffsetReturnsEmptyWhenNull(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $bindings = [];
        $result = $this->grammar->compileOffset($builder, $bindings);

        self::assertSame('', $result);
        self::assertSame([], $bindings);
    }

    public function testCompileOffsetAndLimit(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->limit(5)->offset(10);

        $bindings = [];
        $result = $this->grammar->compileOffsetAndLimit($builder, $bindings);

        self::assertSame('LIMIT ? OFFSET ?', $result);
        self::assertSame([5, 10], $bindings);
    }

    public function testCompileOffsetAndLimitWithOnlyLimit(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->limit(5);

        $bindings = [];
        $result = $this->grammar->compileOffsetAndLimit($builder, $bindings);

        self::assertSame('LIMIT ?', $result);
        self::assertSame([5], $bindings);
    }

    public function testQuoteIdentifierEscapesDoubleQuotes(): void
    {
        self::assertSame('"col""name"', $this->grammar->quoteIdentifier('col"name'));
    }

    public function testWrapTableWithPrefix(): void
    {
        $grammar = new SqliteGrammar('pfx_');

        self::assertSame('"pfx_users"', $grammar->wrapTable('users'));
    }

    public function testWrapTableWithAlias(): void
    {
        self::assertSame('"users" AS "u"', $this->grammar->wrapTable('users AS u'));
    }

    public function testCompileNestedWhereGroup(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->whereEqual('name', 'Alice')
            ->orWhereEqual('name', 'Bob');

        $bindings = [];
        $result = $this->grammar->compileNestedWhereGroup($builder, $bindings);

        self::assertSame('"name" = ? OR "name" = ?', $result);
        self::assertSame(['Alice', 'Bob'], $bindings);
    }

    public function testCompileCountDistinct(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->whereEqual('active', 1);

        $compiled = $this->grammar->compileCountDistinct($builder, 'name');

        self::assertSame(
            'SELECT COUNT(DISTINCT "name") FROM "users" WHERE "active" = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testCompileInsertWithDefaultValues(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsert($builder, []);

        self::assertSame('INSERT INTO "users" DEFAULT VALUES', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testCompileInsertBatchWithNoRows(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertBatch($builder, []);

        self::assertSame('', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testCompileSelectThrowsWhenNoColumnsSelected(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: [],
            from: 'users',
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('No columns selected. Call select() before compiling a query.');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileInsertThrowsWithoutFromTable(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Missing FROM table');

        $void = $this->grammar->compileInsert($builder, ['name' => 'Alice']);
    }

    public function testCompileSelectThrowsForInvalidJoinCondition(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'users',
            joins: [
                /** @phpstan-ignore-next-line */
                new JoinClause('orders', JoinType::Inner, [new stdClass()]),
            ],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Invalid JOIN condition');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileSelectThrowsForInvalidWhereClause(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'users',
            /** @phpstan-ignore-next-line */
            wheres: [new stdClass()],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Invalid WHERE clause');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileSelectThrowsForInvalidHavingClause(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'users',
            groups: ['id'],
            /** @phpstan-ignore-next-line */
            havings: [new stdClass()],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Invalid HAVING clause');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileSelectThrowsForInvalidOrderClause(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'users',
            /** @phpstan-ignore-next-line */
            orders: [new stdClass()],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Invalid ORDER clause');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileSelectThrowsForInvalidUnionClause(): void
    {
        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'users',
            /** @phpstan-ignore-next-line */
            unions: [new stdClass()],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Invalid UNION clause');

        $this->grammar->compileSelect($builder);
    }

    public function testCompileHavingRawAddsBindings(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select(new RawExpression('"active", COUNT(*) AS "cnt"'))
            ->groupBy('active')
            ->havingRaw('COUNT(*) > ?', [2]);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('HAVING COUNT(*) > ?', $compiled->sql);
        self::assertSame([2], $compiled->bindings);
    }

    public function testCompileOrderByExpressionAddsBindings(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->orderBy(DB::ascending(DB::raw('CASE WHEN "active" = ? THEN 0 ELSE 1 END', [1])));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('ORDER BY CASE WHEN "active" = ? THEN 0 ELSE 1 END ASC', $compiled->sql);
        self::assertSame([1], $compiled->bindings);
    }

    public function testCompileGroupByExpression(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select(new RawExpression('COUNT(*) AS "cnt"'))
            ->groupBy(new RawExpression('LENGTH("name")'));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('GROUP BY LENGTH("name")', $compiled->sql);
    }

    public function testCompileOrderByExpression(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->orderBy(DB::ascending(new RawExpression('LENGTH("name")')));

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('ORDER BY LENGTH("name") ASC', $compiled->sql);
    }

    public function testCompileGroupConcatEscapesSeparator(): void
    {
        self::assertSame(
            "GROUP_CONCAT(\"name\", '''x')",
            $this->grammar->compileGroupConcat('"name"', "'x"),
        );
    }

    public function testCompileCteWithNonQueryBuilderCompilable(): void
    {
        $compiled_cte = new class () implements Compilable {
            #[NoDiscard]
            public function toSql(): string
            {
                return 'SELECT 1 AS "id"';
            }

            #[NoDiscard]
            public function getBindings(): array
            {
                return [99];
            }
        };

        $builder = new QueryBuilder(
            connection: $this->createStub(ConnectionInterface::class),
            grammar: $this->grammar,
            columns: ['*'],
            from: 'x',
            ctes: [new CommonTableExpression('x', $compiled_cte, null, false)],
        );

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringStartsWith('WITH "x" AS (SELECT 1 AS "id")', $compiled->sql);
        self::assertSame([99], $compiled->bindings);
    }

    public function testTransactionDdlCommitsOnSuccess(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit');
        $connection->expects(self::never())->method('rollBack');

        $called = false;
        $this->grammar->transactionDDL($connection, static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
    }

    public function testIdentityInsertRunsCallback(): void
    {
        $called = false;

        $this->grammar->identityInsert(
            $this->createStub(ConnectionInterface::class),
            'users',
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertTrue($called);
    }

    public function testTransactionDdlRollsBackAndRethrows(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::never())->method('commit');
        $connection->expects(self::once())->method('rollBack');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('boom');

        $this->grammar->transactionDDL($connection, static function (): void {
            throw new RuntimeException('boom');
        });
    }
}
