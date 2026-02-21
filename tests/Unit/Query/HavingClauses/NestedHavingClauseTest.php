<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\HavingClauses;

use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\HavingClauses\HavingClause;
use Fisharebest\Database\Query\HavingClauses\NestedHavingClause;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NestedHavingClause::class)]
class NestedHavingClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $grammar    = new PostgreSqlGrammar();
        $connection = $this->createStub(ConnectionInterface::class);
        $subQuery   = new QueryBuilder($connection, $grammar);
        $subQuery   = $subQuery->havingGreaterThan('total', 100);

        $clause   = new NestedHavingClause($subQuery);
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertStringStartsWith('(', $sql);
        self::assertStringEndsWith(')', $sql);
        self::assertSame([100], $bindings);
    }

    public function testBoolean(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar    = new PostgreSqlGrammar();
        $subQuery   = new QueryBuilder($connection, $grammar);

        $clause = new NestedHavingClause($subQuery, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsHavingClause(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar    = new PostgreSqlGrammar();
        $subQuery   = new QueryBuilder($connection, $grammar);

        $clause = new NestedHavingClause($subQuery);

        self::assertInstanceOf(HavingClause::class, $clause);
    }
}
