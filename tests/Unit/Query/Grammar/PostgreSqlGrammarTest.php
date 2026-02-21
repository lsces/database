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
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(PostgreSqlGrammar::class)]
class PostgreSqlGrammarTest extends AbstractTestCase
{
    protected GrammarInterface $grammar;

    public function setUp(): void
    {
        parent::setUp();

        $this->grammar = new PostgreSqlGrammar();
    }

    protected function createBuilder(): QueryBuilder
    {
        $connection = $this->createStub(ConnectionInterface::class);

        return new QueryBuilder($connection, $this->grammar);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::PostgreSQL, $this->grammar->driver());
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

    public function testCompileLike(): void
    {
        self::assertSame(
            '"name" LIKE ? ESCAPE ?',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            '"name" ILIKE ? ESCAPE ?',
            $this->grammar->compileLike('"name"', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileRegex(): void
    {
        self::assertSame('"name" ~ ?', $this->grammar->compileRegex('"name"', '?', CaseSensitivity::Sensitive));
        self::assertSame('"name" ~* ?', $this->grammar->compileRegex('"name"', '?', CaseSensitivity::Insensitive));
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

    public function testSelectWithWhereRegexAndILike(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereRegex('name', '^a')
            ->orWhereIRegex('name', 'z$')
            ->whereILike('email', '%@EXAMPLE.com');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM "users"'
            . ' WHERE "name" ~ ?'
            . ' OR "name" ~* ?'
            . ' AND "email" ILIKE ? ESCAPE ?',
            $compiled->sql,
        );
        self::assertSame(['^a', 'z$', '%@EXAMPLE.com', '\\'], $compiled->bindings);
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

        self::assertSame(
            'DELETE FROM "users" WHERE ctid IN (SELECT ctid FROM "users" WHERE "active" = ? LIMIT ?)',
            $compiled->sql,
        );
        self::assertSame([0, 2], $compiled->bindings);
    }

    public function testDeleteWithLimitAndNoWhere(): void
    {
        $compiled = $this->grammar->compileDelete($this->createBuilder()->from('users')->limit(1));

        self::assertSame('DELETE FROM "users" WHERE ctid IN (SELECT ctid FROM "users" LIMIT ?)', $compiled->sql);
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

    public function testWithCteWithNonListColumns(): void
    {
        $cteQuery = $this->createBuilder()
            ->from('orders')
            ->select('user_id', 'total');

        $builder = $this->createBuilder()
            ->withCte('big_spenders', $cteQuery, [3 => 'buyer', 7 => 'amount'])
            ->from('big_spenders')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'WITH "big_spenders" ("buyer", "amount") AS (SELECT "user_id", "total" FROM "orders")'
            . ' SELECT * FROM "big_spenders"',
            $compiled->sql,
        );
    }

    public function testMultipleCtesSql(): void
    {
        $cte1 = $this->createBuilder()
            ->from('users')
            ->select('id')
            ->whereEqual('active', 1);

        $cte2 = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 100);

        $builder = $this->createBuilder()
            ->withCte('active_users', $cte1)
            ->withCte('big_orders', $cte2)
            ->from('active_users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'WITH "active_users" AS (SELECT "id" FROM "users" WHERE "active" = ?), '
            . '"big_orders" AS (SELECT "user_id" FROM "orders" WHERE "total" > ?) '
            . 'SELECT * FROM "active_users"',
            $compiled->sql,
        );
        self::assertSame([1, 100], $compiled->bindings);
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

    // ─── Mutation-killing tests ───────────────────────────────────────

    public function testInsertBatchWithSingleRow(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertBatch($builder, [
            ['name' => 'John'],
        ]);

        self::assertSame(
            'INSERT INTO "users" ("name") VALUES (?)',
            $compiled->sql,
        );
        self::assertSame(['John'], $compiled->bindings);
    }

    public function testCompileInsertGetIdBindingsAreReindexed(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, ['name' => 'John', 'email' => 'j@j.com'], 'id');

        self::assertSame(
            'INSERT INTO "users" ("name", "email") VALUES (?, ?) RETURNING "id"',
            $compiled->sql,
        );
        self::assertSame(['John', 'j@j.com'], $compiled->bindings);
        // Verify bindings are sequential integer keys (array_values was applied)
        self::assertSame([0, 1], array_keys($compiled->bindings));
    }

    public function testCompileAggregateWithCte(): void
    {
        $cteQuery = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 100);

        $builder = $this->createBuilder()
            ->withCte('big_spenders', $cteQuery)
            ->from('big_spenders');

        $compiled = $this->grammar->compileCount($builder, '*');

        self::assertStringStartsWith('WITH "big_spenders" AS (', $compiled->sql);
        self::assertStringContainsString('SELECT COUNT(*)', $compiled->sql);
        self::assertSame([100], $compiled->bindings);
    }

    public function testCteBindingsAreMergedWithExisting(): void
    {
        $cteQuery = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 100);

        $builder = $this->createBuilder()
            ->withCte('big_spenders', $cteQuery)
            ->from('big_spenders')->select('*')
            ->whereEqual('user_id', 5);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame([100, 5], $compiled->bindings);
    }

    public function testCompileColumnsReturnsStar(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('SELECT *', $compiled->sql);
    }

    public function testCompileColumnsReturnsStarForExplicitStar(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM "users"', $compiled->sql);
    }

    public function testCompileFromWithSubquery(): void
    {
        $sub = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->whereEqual('active', 1);

        $builder = $this->createBuilder()
            ->fromSub($sub, 'active_users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('FROM (', $compiled->sql);
        self::assertStringContainsString('AS "active_users"', $compiled->sql);
        self::assertSame([1], $compiled->bindings);
    }

    public function testCompileFromWithoutTableReturnsNoFrom(): void
    {
        $builder = $this->createBuilder()->select('1');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringNotContainsString('FROM', $compiled->sql);
    }

    public function testCompileJoinsReturnEmptyForNoJoins(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringNotContainsString('JOIN', $compiled->sql);
    }

    public function testCrossJoinFollowedByInnerJoin(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->crossJoin('roles')
            ->join('permissions', ['permissions.role_id' => 'roles.id']);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('CROSS JOIN "roles"', $compiled->sql);
        self::assertStringContainsString('INNER JOIN "permissions"', $compiled->sql);
    }

    public function testCompileWheresReturnsEmptyForNoWheres(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringNotContainsString('WHERE', $compiled->sql);
    }

    public function testMultipleHavingClausesAreJoinedWithAnd(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingGreaterThan('total', 100)
            ->havingLessThan('total', 1000);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('HAVING "total" > ? AND "total" < ?', $compiled->sql);
        self::assertSame([100, 1000], $compiled->bindings);
    }

    public function testOrHavingClausesAreJoinedWithOr(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingGreaterThan('total', 1000)
            ->orHavingLessThan('total', 10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('HAVING "total" > ? OR "total" < ?', $compiled->sql);
        self::assertSame([1000, 10], $compiled->bindings);
    }

    public function testNestedHavingGroupsControlPrecedence(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingGreaterThan('orders', 5)
            ->havingNested(
                static fn (QueryBuilder $query): QueryBuilder => $query
                    ->havingGreaterThan('total', 1000)
                    ->orHavingLessThan('total', 10),
            );

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString(
            'HAVING "orders" > ? AND ("total" > ? OR "total" < ?)',
            $compiled->sql,
        );
        self::assertSame([5, 1000, 10], $compiled->bindings);
    }

    public function testOrHavingRawIsJoinedWithOr(): void
    {
        $builder = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingGreaterThan('total', 100)
            ->orHavingRaw('COUNT(*) > ?', [3]);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringContainsString('HAVING "total" > ? OR COUNT(*) > ?', $compiled->sql);
        self::assertSame([100, 3], $compiled->bindings);
    }

    public function testCompileUnionsReturnsEmptyForNoUnions(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertStringNotContainsString('UNION', $compiled->sql);
    }

    public function testUnionBindingsAreMergedWithMainQuery(): void
    {
        $second = $this->createBuilder()
            ->from('admins')
            ->select('name')
            ->whereEqual('active', 1);

        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->whereEqual('role', 'admin')
            ->union($second);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(['admin', 1], $compiled->bindings);
    }

    public function testWrapHandlesColumnAlias(): void
    {
        $result = $this->grammar->wrapColumn('name AS user_name');

        self::assertSame('"name" AS "user_name"', $result);
    }

    public function testWrapTableHandlesAlias(): void
    {
        $result = $this->grammar->wrapTable('users AS u');

        self::assertSame('"users" AS "u"', $result);
    }

    public function testWrapTableAppliesPrefixToAlias(): void
    {
        $grammar = new PostgreSqlGrammar('pfx_');

        $result = $grammar->wrapTable('users AS u');

        self::assertSame('"pfx_users" AS "u"', $result);
    }

    public function testWrapValueEscapesDoubleQuotes(): void
    {
        $result = $this->grammar->wrapColumn('col"name');

        self::assertSame('"col""name"', $result);
    }

    public function testTwoCtesMergeBindings(): void
    {
        $cte1 = $this->createBuilder()
            ->from('users')
            ->select('id')
            ->whereEqual('active', 1);

        $cte2 = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 100);

        $builder = $this->createBuilder()
            ->withCte('active_users', $cte1)
            ->withCte('big_orders', $cte2)
            ->from('active_users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame([1, 100], $compiled->bindings);
    }

    public function testFromSubMergesBindingsWithCte(): void
    {
        $cte = $this->createBuilder()
            ->from('users')
            ->select('id', 'name')
            ->whereEqual('active', 1);

        $sub = $this->createBuilder()
            ->from('orders')
            ->select('user_id')
            ->whereGreaterThan('total', 50);

        $builder = $this->createBuilder()
            ->withCte('active_users', $cte)
            ->fromSub($sub, 'big_orders')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        // CTE binding (1) comes before fromSub binding (50)
        self::assertSame([1, 50], $compiled->bindings);
    }
}
