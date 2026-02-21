<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\InWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(InWhereClause::class)]
class InWhereClauseTest extends AbstractTestCase
{
    public function testToSqlWithArray(): void
    {
        $clause = new InWhereClause('status', ['active', 'pending']);
        $grammar = new PostgreSqlGrammar();
        $bindings = ['existing'];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"status" IN (?, ?)', $sql);
        self::assertSame(['existing', 'active', 'pending'], $bindings);
    }

    public function testToSqlWithEmptyArray(): void
    {
        $clause = new InWhereClause('id', []);
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('0 = 1', $sql);
        self::assertSame([], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new InWhereClause('x', [1], LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new InWhereClause('x', [1]);

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
