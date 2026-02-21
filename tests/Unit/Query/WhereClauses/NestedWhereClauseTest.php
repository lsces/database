<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\WhereClauses\NestedWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NestedWhereClause::class)]
class NestedWhereClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $grammar = new PostgreSqlGrammar();
        $connection = $this->createStub(ConnectionInterface::class);
        $subQuery = new QueryBuilder($connection, $grammar);
        $subQuery = $subQuery->from('users')->whereEqual('active', 1);

        $clause = new NestedWhereClause($subQuery);
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertStringStartsWith('(', $sql);
        self::assertStringEndsWith(')', $sql);
    }

    public function testBoolean(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar = new PostgreSqlGrammar();
        $subQuery = new QueryBuilder($connection, $grammar);

        $clause = new NestedWhereClause($subQuery, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar = new PostgreSqlGrammar();
        $subQuery = new QueryBuilder($connection, $grammar);

        $clause = new NestedWhereClause($subQuery);

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
