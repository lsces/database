<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\ComparisonOperator;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\BasicWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(BasicWhereClause::class)]
class BasicWhereClauseTest extends AbstractTestCase
{
    public function testToSqlWithStringColumn(): void
    {
        $clause = new BasicWhereClause('age', ComparisonOperator::GreaterThan, 18);
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"age" > ?', $sql);
        self::assertSame([18], $bindings);
    }

    public function testToSqlWithExpression(): void
    {
        $expr = new RawExpression('LOWER(name)');
        $clause = new BasicWhereClause($expr, ComparisonOperator::Equal, 'john');
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('LOWER(name) = ?', $sql);
        self::assertSame(['john'], $bindings);
    }

    public function testToSqlWithExpressionValue(): void
    {
        $value   = new RawExpression('NOW()');
        $clause  = new BasicWhereClause('created_at', ComparisonOperator::LessThan, $value);
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"created_at" < NOW()', $sql);
        self::assertSame([], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new BasicWhereClause('x', ComparisonOperator::Equal, 1, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new BasicWhereClause('x', ComparisonOperator::Equal, 1);

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
