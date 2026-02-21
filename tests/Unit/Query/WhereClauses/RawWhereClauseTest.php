<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\RawWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(RawWhereClause::class)]
class RawWhereClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $clause = new RawWhereClause('x > ?', [5]);
        $grammar = new PostgreSqlGrammar();
        $bindings = ['existing'];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('x > ?', $sql);
        self::assertSame(['existing', 5], $bindings);
    }

    public function testDefaultBindings(): void
    {
        $clause = new RawWhereClause('1 = 1');
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('1 = 1', $sql);
        self::assertSame([], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new RawWhereClause('x = 1', [], LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testDefaultBoolean(): void
    {
        $clause = new RawWhereClause('x = 1');

        self::assertSame(LogicalOperator::And, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new RawWhereClause('1');

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
