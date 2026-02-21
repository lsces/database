<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\GroupConcatExpression;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(GroupConcatExpression::class)]
class GroupConcatExpressionTest extends AbstractTestCase
{
    public function testCompilesForEachGrammar(): void
    {
        $expression = new GroupConcatExpression('users.name', " | 'x");

        self::assertSame(
            "STRING_AGG(\"pfx_users\".\"name\", ' | ''x')",
            $expression->compile(new PostgreSqlGrammar('pfx_')),
        );
        self::assertSame(
            "STRING_AGG([pfx_users].[name], ' | ''x')",
            $expression->compile(new SqlServerGrammar('pfx_')),
        );
        self::assertSame(
            "GROUP_CONCAT(`pfx_users`.`name` SEPARATOR ' | ''x')",
            $expression->compile(new MySqlGrammar('pfx_')),
        );
        self::assertSame(
            "GROUP_CONCAT(`pfx_users`.`name` SEPARATOR ' | ''x')",
            $expression->compile(new MariaDbGrammar('pfx_')),
        );
        self::assertSame(
            "GROUP_CONCAT(\"pfx_users\".\"name\", ' | ''x')",
            $expression->compile(new SqliteGrammar('pfx_')),
        );
        self::assertSame(
            "LIST(\"pfx_users\".\"name\", ' | ''x')",
            $expression->compile(new FirebirdGrammar('pfx_')),
        );
        self::assertSame([], $expression->getBindings());
    }

    public function testCompilesColumnExpressionAndForwardsBindings(): void
    {
        $expression = new GroupConcatExpression(new RawExpression('COALESCE("name", ?)', ['unknown']));

        self::assertSame(
            'GROUP_CONCAT(COALESCE("name", ?), \',\')',
            $expression->compile(new SqliteGrammar()),
        );
        self::assertSame(['unknown'], $expression->getBindings());
    }

    public function testDefaultSeparator(): void
    {
        $expression = new GroupConcatExpression('name');

        self::assertSame('GROUP_CONCAT("name", \',\')', $expression->compile(new SqliteGrammar()));
    }
}
