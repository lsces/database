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
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\Value;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(SqlServerGrammar::class)]
class SqlServerGrammarTest extends AbstractTestCase
{
    protected GrammarInterface $grammar;

    public function setUp(): void
    {
        parent::setUp();

        $this->grammar = new SqlServerGrammar();
    }

    protected function createBuilder(): QueryBuilder
    {
        $connection = $this->createStub(ConnectionInterface::class);

        return new QueryBuilder($connection, $this->grammar);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::SqlServer, $this->grammar->driver());
    }

    public function testSupportsBatchInsert(): void
    {
        self::assertTrue($this->grammar->supportsBatchInsert());
    }

    public function testSupportsReturning(): void
    {
        self::assertTrue($this->grammar->supportsReturning());
    }

    public function testWrapUsesBrackets(): void
    {
        self::assertSame('[users]', $this->grammar->wrapColumn('users'));
        self::assertSame('[users].[name]', $this->grammar->wrapColumn('users.name'));
        self::assertSame('[users].[name] AS [n]', $this->grammar->wrapColumn('users.name AS n'));
    }

    public function testConcat(): void
    {
        self::assertSame('CONCAT([a], [b])', $this->grammar->compileConcat(['[a]', '[b]']));
    }

    public function testRegexThrowsException(): void
    {
        $this->expectException(UnsupportedFeatureException::class);
        $void = $this->grammar->compileRegex('[name]', '?', CaseSensitivity::Sensitive);
    }

    public function testCompileLike(): void
    {
        self::assertSame(
            '[name] LIKE ? ESCAPE ?',
            $this->grammar->compileLike('[name]', '?', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            'LOWER([name]) LIKE LOWER(?) ESCAPE ?',
            $this->grammar->compileLike('[name]', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileGroupConcatEscapesSeparator(): void
    {
        self::assertSame(
            "STRING_AGG([name], '''x')",
            $this->grammar->compileGroupConcat('[name]', "'x"),
        );
    }

    public function testSimpleSelect(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM [users]', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithColumns(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('name', 'email');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT [name], [email] FROM [users]',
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
            'SELECT DISTINCT [name] FROM [users]',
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
            'SELECT * FROM [users] WHERE [id] = ?',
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
            'SELECT * FROM [users] WHERE [active] = ? AND [age] > ?',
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
            'SELECT * FROM [users] WHERE [role] = ? OR [role] = ?',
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
            'SELECT * FROM [users] WHERE [id] IN (?, ?, ?)',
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
            'SELECT * FROM [users] WHERE [id] NOT IN (?, ?)',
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

        self::assertSame('SELECT * FROM [users] WHERE 0 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithEmptyWhereNotIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNotIn('id', []);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM [users] WHERE 1 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithWhereNull(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNull('deleted_at');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM [users] WHERE [deleted_at] IS NULL',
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
            'SELECT * FROM [users] WHERE [email] IS NOT NULL',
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
            'SELECT * FROM [users] WHERE [age] BETWEEN ? AND ?',
            $compiled->sql,
        );
        self::assertSame([18, 65], $compiled->bindings);
    }

    public function testSelectWithWhereExists(): void
    {
        $sub = $this->createBuilder()
            ->from('orders')
            ->select('1')
            ->whereRaw('[orders].[user_id] = [users].[id]');

        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereExists($sub);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM [users] WHERE EXISTS'
            . ' (SELECT [1] FROM [orders] WHERE [orders].[user_id] = [users].[id])',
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
            'SELECT * FROM [users] WHERE [active] = ?'
            . ' AND ([age] > ? OR [role] = ?)',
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
            'SELECT * FROM [users] INNER JOIN [orders]'
            . ' ON [orders].[user_id] = [users].[id]',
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
            'SELECT * FROM [individuals] INNER JOIN [names]'
            . ' ON [n_file] = [i_file] AND [n_id] = [i_id]',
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
            'SELECT * FROM [users] LEFT JOIN [profiles]'
            . ' ON [profiles].[user_id] = [users].[id]',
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
            'SELECT * FROM [users] LEFT JOIN [user_setting] AS [us]'
            . ' ON [us].[user_id] = [users].[id] AND [us].[setting_name] = ?',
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
            'SELECT * FROM [users] CROSS JOIN [roles]',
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
            'SELECT [user_id] FROM [orders] GROUP BY [user_id]',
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
            'SELECT [user_id] FROM [orders]'
            . ' GROUP BY [user_id] HAVING [total] > ?',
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
            'SELECT * FROM [users] ORDER BY [name] ASC',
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
            'SELECT * FROM [users] ORDER BY [created_at] DESC',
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
            'SELECT TOP (?) * FROM [users] ORDER BY [id] ASC',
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
            'SELECT * FROM [users] ORDER BY [id] ASC OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            $compiled->sql,
        );
        self::assertSame([20, 10], $compiled->bindings);
    }

    public function testLimitOnlyAddsOffsetZero(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->orderBy(DB::ascending('id'))
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT TOP (?) * FROM [users] ORDER BY [id] ASC',
            $compiled->sql,
        );
        self::assertSame([10], $compiled->bindings);
    }

    public function testLimitWithoutOrderBy(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT TOP (?) * FROM [users]', $compiled->sql);
        self::assertSame([10], $compiled->bindings);
    }

    public function testLimitWithZeroOffsetWithoutOrderBy(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->limit(10)->offset(0);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT TOP (?) * FROM [users]', $compiled->sql);
        self::assertSame([10], $compiled->bindings);
    }

    public function testZeroOffsetWithoutLimitOrOrderBy(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*')->offset(0);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM [users]', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testLimitBindingPrecedesColumnAndWhereBindings(): void
    {
        $builder = $this->createBuilder()->from('users')
            ->select(new RawExpression('?', ['selected']))
            ->whereEqual('id', 3)
            ->limit(1);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT TOP (?) ? FROM [users] WHERE [id] = ?', $compiled->sql);
        self::assertSame([1, 'selected', 3], $compiled->bindings);
    }

    public function testLimitOnUnionWithOrderBy(): void
    {
        $second = $this->createBuilder()->from('admins')->select('name');
        $builder = $this->createBuilder()->from('users')->select('name')
            ->union($second)->orderBy(DB::ascending('name'))->limit(10);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT [name] FROM [users] UNION SELECT [name] FROM [admins]'
            . ' ORDER BY [name] ASC OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            $compiled->sql,
        );
        self::assertSame([0, 10], $compiled->bindings);
    }

    public function testLimitOnUnionWithoutOrderByThrows(): void
    {
        $second = $this->createBuilder()->from('admins')->select('name');
        $builder = $this->createBuilder()->from('users')->select('name')->union($second)->limit(10);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('LIMIT on a UNION requires ORDER BY on SQL Server.');

        $this->grammar->compileSelect($builder);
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
            'SELECT [name] FROM [users]'
            . ' UNION SELECT [name] FROM [admins]',
            $compiled->sql,
        );
    }

    public function testInsert(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsert($builder, ['name' => 'John', 'email' => 'john@example.com']);

        self::assertSame(
            'INSERT INTO [users] ([name], [email]) VALUES (?, ?)',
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
            'INSERT INTO [users] ([name], [email]) VALUES (?, ?), (?, ?)',
            $compiled->sql,
        );
        self::assertSame(['John', 'john@example.com', 'Jane', 'jane@example.com'], $compiled->bindings);
    }

    public function testInsertGetId(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, ['name' => 'John'], 'id');

        self::assertSame(
            'INSERT INTO [users] ([name]) OUTPUT INSERTED.[id] VALUES (?)',
            $compiled->sql,
        );
        self::assertSame(['John'], $compiled->bindings);
    }

    public function testInsertGetIdWithExpressions(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, [
            'name'  => QueryBuilder::raw('UPPER(?)', ['john']),
            'email' => 'john@example.com',
        ], 'id');

        self::assertSame(
            'INSERT INTO [users] ([name], [email]) OUTPUT INSERTED.[id] VALUES (UPPER(?), ?)',
            $compiled->sql,
        );
        self::assertSame(['john', 'john@example.com'], $compiled->bindings);
    }

    public function testInsertGetIdWithDefaultValues(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, [], 'id');

        self::assertSame(
            'INSERT INTO [users] OUTPUT INSERTED.[id] DEFAULT VALUES',
            $compiled->sql,
        );
        self::assertSame([], $compiled->bindings);
    }

    public function testUpdate(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->whereEqual('id', 1);

        $compiled = $this->grammar->compileUpdate($builder, ['name' => 'Jane']);

        self::assertSame(
            'UPDATE [users] SET [name] = ? WHERE [id] = ?',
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
            'DELETE FROM [users] WHERE [id] = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testDeleteWithLimit(): void
    {
        $builder  = $this->createBuilder()->from('users')->whereEqual('active', 0)->limit(2);
        $compiled = $this->grammar->compileDelete($builder);

        self::assertSame('DELETE TOP (?) FROM [users] WHERE [active] = ?', $compiled->sql);
        self::assertSame([2, 0], $compiled->bindings);
    }

    public function testCompileInsertOrUpdate(): void
    {
        $builder  = $this->createBuilder()->from('settings');
        $compiled = $this->grammar->compileInsertOrUpdate(
            $builder,
            ['key' => 'theme'],
            ['value' => 'dark'],
            ['value' => 'dark'],
        );

        self::assertStringContainsString(
            'MERGE INTO [settings] WITH (HOLDLOCK)',
            $compiled->sql,
        );
        self::assertStringContainsString(
            'WHEN MATCHED THEN UPDATE SET [value] = ?',
            $compiled->sql,
        );
        self::assertStringContainsString(
            'WHEN NOT MATCHED THEN INSERT',
            $compiled->sql,
        );
    }

    public function testCompileExists(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('*')
            ->whereEqual('active', 1);

        $compiled = $this->grammar->compileExists($builder);

        self::assertSame(
            'SELECT CASE WHEN EXISTS (SELECT * FROM [users] WHERE [active] = ?) THEN 1 ELSE 0 END',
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
            'WITH [big_spenders] AS (SELECT [user_id] FROM [orders]'
            . ' WHERE [total] > ?) SELECT * FROM [big_spenders]',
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

        self::assertStringStartsWith('WITH RECURSIVE [tree] AS (', $compiled->sql);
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
            'SELECT COUNT(*) FROM [users] WHERE [active] = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testWrapValueEscapesBrackets(): void
    {
        $result = $this->grammar->wrapColumn('col]name');

        self::assertSame('[col]]name]', $result);
    }

    public function testCompileInsertOrUpdateVerifiesMergeStructure(): void
    {
        $builder  = $this->createBuilder()->from('settings');
        $compiled = $this->grammar->compileInsertOrUpdate(
            $builder,
            ['key' => 'theme'],
            ['value' => 'dark'],
            ['value' => 'light'],
        );

        self::assertStringContainsString(
            'ON [settings].[key] = ?',
            $compiled->sql,
        );
        self::assertStringContainsString('USING (SELECT 1 AS marker) AS source', $compiled->sql);
        self::assertStringContainsString('VALUES (?, ?)', $compiled->sql);
        self::assertStringContainsString('INSERT ([key], [value])', $compiled->sql);
        self::assertStringEndsWith(';', $compiled->sql);
        self::assertSame(['theme', 'light', 'theme', 'dark'], $compiled->bindings);
        self::assertSame([0, 1, 2, 3], array_keys($compiled->bindings));
    }

    public function testIdentityInsertAlwaysTurnsOffIdentityInsert(): void
    {
        $statements = [];
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->exactly(2))
            ->method('exec')
            ->willReturnCallback(static function (string $sql) use (&$statements): int {
                $statements[] = $sql;

                return 0;
            });

        try {
            $this->grammar->identityInsert($connection, 'users', static function (): void {
                throw new RuntimeException('boom');
            });
            self::fail('Expected RuntimeException');
        } catch (RuntimeException $ex) {
            self::assertSame('boom', $ex->getMessage());
        }

        self::assertSame(
            ['SET IDENTITY_INSERT [users] ON', 'SET IDENTITY_INSERT [users] OFF'],
            $statements,
        );
    }
}
