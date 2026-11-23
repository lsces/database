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
use Fisharebest\Database\Query\Grammar\AbstractMySqlGrammar;
use Fisharebest\Database\Query\Grammar\AbstractSqlGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\Value;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractMySqlGrammar::class)]
#[CoversClass(AbstractSqlGrammar::class)]
#[CoversClass(MySqlGrammar::class)]
class MySqlGrammarTest extends AbstractTestCase
{
    protected GrammarInterface $grammar;

    public function setUp(): void
    {
        parent::setUp();

        $this->grammar = new MySqlGrammar();
    }

    protected function createBuilder(): QueryBuilder
    {
        $connection = $this->createStub(ConnectionInterface::class);

        return new QueryBuilder($connection, $this->grammar);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::MySQL, $this->grammar->driver());
    }

    public function testSupportsBatchInsert(): void
    {
        self::assertTrue($this->grammar->supportsBatchInsert());
    }

    public function testSupportsReturning(): void
    {
        self::assertFalse($this->grammar->supportsReturning());
    }

    public function testWrapUsesBackticks(): void
    {
        self::assertSame('`users`', $this->grammar->wrapColumn('users'));
        self::assertSame('`users`.`name`', $this->grammar->wrapColumn('users.name'));
        self::assertSame('`users`.`name` AS `n`', $this->grammar->wrapColumn('users.name AS n'));
    }

    public function testTablePrefix(): void
    {
        $grammar = new MySqlGrammar('wt_');
        $connection = $this->createStub(ConnectionInterface::class);
        $builder = (new QueryBuilder($connection, $grammar))
            ->from('users')->select('*')->whereEqual('id', 1);

        $compiled = $grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM `wt_users` WHERE `id` = ?', $compiled->sql);
    }

    public function testWrapValueUsesBackticks(): void
    {
        $sql = $this->grammar->wrapColumn('column_name');

        self::assertSame('`column_name`', $sql);
    }

    public function testWrapValueEscapesBackticks(): void
    {
        $sql = $this->grammar->wrapColumn('col`umn');

        self::assertSame('`col``umn`', $sql);
    }

    public function testCompileConcat(): void
    {
        $result = $this->grammar->compileConcat(['a', 'b', 'c']);

        self::assertSame('CONCAT(a, b, c)', $result);
    }

    public function testConcat(): void
    {
        self::assertSame('CONCAT(`a`, `b`, `c`)', $this->grammar->compileConcat(['`a`', '`b`', '`c`']));
    }

    public function testCompileGroupConcatDefault(): void
    {
        $result = $this->grammar->compileGroupConcat('name');

        self::assertSame("GROUP_CONCAT(name SEPARATOR ',')", $result);
    }

    public function testGroupConcat(): void
    {
        self::assertSame("GROUP_CONCAT(name SEPARATOR ',')", $this->grammar->compileGroupConcat('name'));
        self::assertSame("GROUP_CONCAT(name SEPARATOR '; ')", $this->grammar->compileGroupConcat('name', '; '));
        self::assertSame("GROUP_CONCAT(name SEPARATOR '''s')", $this->grammar->compileGroupConcat('name', "'s"));
    }

    public function testCompileGroupConcatWithSeparator(): void
    {
        $result = $this->grammar->compileGroupConcat('name', ' | ');

        self::assertSame("GROUP_CONCAT(name SEPARATOR ' | ')", $result);
    }

    public function testCompileRegex(): void
    {
        self::assertSame(
            "REGEXP_LIKE(`title`, ?, 'c')",
            $this->grammar->compileRegex('`title`', '?', CaseSensitivity::Sensitive),
        );

        self::assertSame(
            "REGEXP_LIKE(`name`, ?, 'i')",
            $this->grammar->compileRegex('`name`', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testCompileILike(): void
    {
        self::assertSame(
            'LOWER(`name`) LIKE LOWER(?) ESCAPE ?',
            $this->grammar->compileLike('`name`', '?', '?', CaseSensitivity::Insensitive),
        );
    }

    public function testSimpleSelect(): void
    {
        $builder = $this->createBuilder()->from('users')->select('*');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM `users`', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithColumns(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('name', 'email');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT `name`, `email` FROM `users`',
            $compiled->sql,
        );
    }

    public function testSelectWithWhereRegexAndILike(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereRegex('name', '^a')
            ->whereIRegex('name', 'z$')
            ->whereILike('email', '%@EXAMPLE.com');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM `users`'
            . " WHERE REGEXP_LIKE(`name`, ?, 'c')"
            . " AND REGEXP_LIKE(`name`, ?, 'i')"
            . ' AND LOWER(`email`) LIKE LOWER(?) ESCAPE ?',
            $compiled->sql,
        );
        self::assertSame(['^a', 'z$', '%@EXAMPLE.com', '\\'], $compiled->bindings);
    }

    public function testSelectDistinct(): void
    {
        $builder = $this->createBuilder()
            ->from('users')
            ->select('name')
            ->distinct();

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT DISTINCT `name` FROM `users`',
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
            'SELECT * FROM `users` WHERE `id` = ?',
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
            'SELECT * FROM `users` WHERE `active` = ? AND `age` > ?',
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
            'SELECT * FROM `users` WHERE `role` = ? OR `role` = ?',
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
            'SELECT * FROM `users` WHERE `id` IN (?, ?, ?)',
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
            'SELECT * FROM `users` WHERE `id` NOT IN (?, ?)',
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

        self::assertSame('SELECT * FROM `users` WHERE 0 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithEmptyWhereNotIn(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNotIn('id', []);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame('SELECT * FROM `users` WHERE 1 = 1', $compiled->sql);
        self::assertSame([], $compiled->bindings);
    }

    public function testSelectWithWhereNull(): void
    {
        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereNull('deleted_at');

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM `users` WHERE `deleted_at` IS NULL',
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
            'SELECT * FROM `users` WHERE `email` IS NOT NULL',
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
            'SELECT * FROM `users` WHERE `age` BETWEEN ? AND ?',
            $compiled->sql,
        );
        self::assertSame([18, 65], $compiled->bindings);
    }

    public function testSelectWithWhereExists(): void
    {
        $sub = $this->createBuilder()
            ->from('orders')
            ->select('1')
            ->whereRaw('`orders`.`user_id` = `users`.`id`');

        $builder = $this->createBuilder()
            ->from('users')->select('*')
            ->whereExists($sub);

        $compiled = $this->grammar->compileSelect($builder);

        self::assertSame(
            'SELECT * FROM `users` WHERE EXISTS'
            . ' (SELECT `1` FROM `orders` WHERE `orders`.`user_id` = `users`.`id`)',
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
            'SELECT * FROM `users` WHERE `active` = ?'
            . ' AND (`age` > ? OR `role` = ?)',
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
            'SELECT * FROM `users` INNER JOIN `orders`'
            . ' ON `orders`.`user_id` = `users`.`id`',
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
            'SELECT * FROM `individuals` INNER JOIN `names`'
            . ' ON `n_file` = `i_file` AND `n_id` = `i_id`',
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
            'SELECT * FROM `users` LEFT JOIN `profiles`'
            . ' ON `profiles`.`user_id` = `users`.`id`',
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
            'SELECT * FROM `users` LEFT JOIN `user_setting` AS `us`'
            . ' ON `us`.`user_id` = `users`.`id` AND `us`.`setting_name` = ?',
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
            'SELECT * FROM `users` CROSS JOIN `roles`',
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
            'SELECT `user_id` FROM `orders` GROUP BY `user_id`',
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
            'SELECT `user_id` FROM `orders`'
            . ' GROUP BY `user_id` HAVING `total` > ?',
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
            'SELECT * FROM `users` ORDER BY `name` ASC',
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
            'SELECT * FROM `users` ORDER BY `created_at` DESC',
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
            'SELECT * FROM `users` ORDER BY `id` ASC LIMIT ?',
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
            'SELECT * FROM `users` ORDER BY `id` ASC LIMIT ? OFFSET ?',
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

        self::assertSame('SELECT * FROM `users` LIMIT ?', $compiled->sql);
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
            'SELECT `name` FROM `users`'
            . ' UNION SELECT `name` FROM `admins`',
            $compiled->sql,
        );
    }

    public function testInsert(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsert($builder, ['name' => 'John', 'email' => 'john@example.com']);

        self::assertSame(
            'INSERT INTO `users` (`name`, `email`) VALUES (?, ?)',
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
            'INSERT INTO `users` (`name`, `email`) VALUES (?, ?), (?, ?)',
            $compiled->sql,
        );
        self::assertSame(['John', 'john@example.com', 'Jane', 'jane@example.com'], $compiled->bindings);
    }

    public function testInsertGetId(): void
    {
        $builder = $this->createBuilder()->from('users');

        $compiled = $this->grammar->compileInsertGetId($builder, ['name' => 'John'], 'id');

        self::assertSame(
            'INSERT INTO `users` (`name`) VALUES (?)',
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
            'UPDATE `users` SET `name` = ? WHERE `id` = ?',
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
            'DELETE FROM `users` WHERE `id` = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testDeleteWithLimit(): void
    {
        $builder  = $this->createBuilder()->from('users')->whereEqual('active', 0)->limit(2);
        $compiled = $this->grammar->compileDelete($builder);

        self::assertSame('DELETE FROM `users` WHERE `active` = ? LIMIT ?', $compiled->sql);
        self::assertSame([0, 2], $compiled->bindings);
    }

    public function testCompileInsertOrUpdate(): void
    {
        $builder = $this->createBuilder()->from('users');

        $result = $this->grammar->compileInsertOrUpdate(
            $builder,
            ['email' => 'test@example.com'],
            ['name' => 'Test'],
            ['name' => 'Updated'],
        );

        self::assertStringContainsString('INSERT INTO', $result->sql);
        self::assertStringContainsString('ON DUPLICATE KEY UPDATE', $result->sql);
        self::assertStringContainsString('`name` = ?', $result->sql);
        self::assertSame(['test@example.com', 'Test', 'Updated'], $result->bindings);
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
            'INSERT INTO `settings` (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?',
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
            'SELECT EXISTS (SELECT * FROM `users` WHERE `active` = ?)',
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
            'WITH `big_spenders` AS (SELECT `user_id` FROM `orders`'
            . ' WHERE `total` > ?) SELECT * FROM `big_spenders`',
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

        self::assertStringStartsWith('WITH RECURSIVE `tree` AS (', $compiled->sql);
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
            'SELECT COUNT(*) FROM `users` WHERE `active` = ?',
            $compiled->sql,
        );
        self::assertSame([1], $compiled->bindings);
    }

    public function testTransactionDdlRunsWithoutTransaction(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->expects($this->never())->method('beginTransaction');
        $connection->expects($this->never())->method('commit');
        $connection->expects($this->never())->method('rollBack');

        $called = false;
        $this->grammar->transactionDDL($connection, static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
    }
}
