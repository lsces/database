<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\ColumnExpression;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ColumnExpression::class)]
class ColumnExpressionTest extends AbstractTestCase
{
    public function testCompilesQualifiedColumnWithPrefix(): void
    {
        $expression = new ColumnExpression('users.name');

        self::assertSame('"pfx_users"."name"', $expression->compile(new SqliteGrammar('pfx_')));
        self::assertSame('`pfx_users`.`name`', $expression->compile(new MySqlGrammar('pfx_')));
        self::assertSame([], $expression->getBindings());
    }

    public function testCompilesAliasWithoutPrefix(): void
    {
        $expression = new ColumnExpression('u.name');

        self::assertSame('"u"."name"', $expression->compile(new SqliteGrammar('pfx_'), ['u']));
    }
}
