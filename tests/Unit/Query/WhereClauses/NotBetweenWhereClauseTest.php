<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\NotBetweenWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NotBetweenWhereClause::class)]
class NotBetweenWhereClauseTest extends AbstractTestCase
{
    public function testCreateWithSameTypeBoundaries(): void
    {
        $clause = new NotBetweenWhereClause('age', 1, 10);

        self::assertSame(1, $clause->lower);
        self::assertSame(10, $clause->upper);
    }

    public function testCreateWithMixedTypeBoundariesThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Between range boundaries must have the same type.');

        new NotBetweenWhereClause('age', 1, '10');
    }

    public function testCreateWithLowerGreaterThanUpperThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Lower boundary greater than upper boundary.');

        new NotBetweenWhereClause('age', 65, 18);
    }

    public function testToSql(): void
    {
        $clause = new NotBetweenWhereClause('age', 18, 65);
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"age" NOT BETWEEN ? AND ?', $sql);
        self::assertSame([18, 65], $bindings);
    }

    public function testToSqlWithSameUpperAndLower(): void
    {
        $clause = new NotBetweenWhereClause('age', 20, 20);
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"age" NOT BETWEEN ? AND ?', $sql);
        self::assertSame([20, 20], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new NotBetweenWhereClause('x', 1, 10, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new NotBetweenWhereClause('x', 1, 10);

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
