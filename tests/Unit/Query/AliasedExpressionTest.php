<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\AliasedExpression;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AliasedExpression::class)]
class AliasedExpressionTest extends AbstractTestCase
{
    public function testColumnUsesQueryAliasesAndGrammarQuoting(): void
    {
        $expression = new AliasedExpression('u.name', 'display"name');

        self::assertSame(
            '"u"."name" AS "display""name"',
            $expression->compile(new SqliteGrammar('pfx_'), ['u']),
        );
        self::assertSame(
            '`u`.`name` AS `display"name`',
            $expression->compile(new MySqlGrammar('pfx_'), ['u']),
        );
        self::assertSame([], $expression->getBindings());
    }

    public function testNestedExpressionRetainsBindings(): void
    {
        $expression = new AliasedExpression(
            new FunctionExpression('COALESCE(%s, %s)', ['users.name', new RawExpression('?', ['Anonymous'])]),
            'display_name',
        );

        self::assertSame(
            'COALESCE("pfx_users"."name", ?) AS "display_name"',
            $expression->compile(new SqliteGrammar('pfx_')),
        );
        self::assertSame(['Anonymous'], $expression->getBindings());
    }
}
