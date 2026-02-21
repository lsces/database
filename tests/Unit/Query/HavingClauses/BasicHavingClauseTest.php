<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\HavingClauses;

use Fisharebest\Database\Query\ComparisonOperator;
use Fisharebest\Database\DB;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\HavingClauses\BasicHavingClause;
use Fisharebest\Database\Query\HavingClauses\HavingClause;
use Fisharebest\Database\Query\LogicalOperator;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(BasicHavingClause::class)]
class BasicHavingClauseTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $clause = new BasicHavingClause('total', ComparisonOperator::GreaterThan, 100);

        self::assertSame('total', $clause->column);
        self::assertSame(ComparisonOperator::GreaterThan, $clause->operator);
        self::assertSame(100, $clause->value);
    }

    public function testToSql(): void
    {
        $clause   = new BasicHavingClause('total', ComparisonOperator::GreaterThan, 100);
        $grammar  = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"total" > ?', $sql);
        self::assertSame([100], $bindings);
    }

    public function testToSqlWithExpressions(): void
    {
        $clause = new BasicHavingClause(
            DB::coalesce(DB::count(), DB::value(0)),
            ComparisonOperator::GreaterThan,
            DB::value(1),
        );
        $grammar  = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('COALESCE(COUNT(*), ?) > ?', $sql);
        self::assertSame([0, 1], $bindings);
    }

    public function testWithNullValue(): void
    {
        $clause = new BasicHavingClause('count', ComparisonOperator::Equal, null);

        self::assertNull($clause->value);
    }

    public function testBoolean(): void
    {
        $clause = new BasicHavingClause('x', ComparisonOperator::Equal, 1, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsHavingClause(): void
    {
        $clause = new BasicHavingClause('x', ComparisonOperator::Equal, 1);

        self::assertInstanceOf(HavingClause::class, $clause);
    }
}
