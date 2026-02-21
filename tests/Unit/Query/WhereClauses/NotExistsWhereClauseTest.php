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
use Fisharebest\Database\Query\WhereClauses\NotExistsWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NotExistsWhereClause::class)]
class NotExistsWhereClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $grammar = new PostgreSqlGrammar();
        $connection = $this->createStub(ConnectionInterface::class);
        $subQuery = (new QueryBuilder($connection, $grammar))
            ->select('1')->from('orders')->whereEqual('user_id', 5);

        $clause = new NotExistsWhereClause($subQuery);
        $bindings = ['existing'];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertStringStartsWith('NOT EXISTS (', $sql);
        self::assertStringEndsWith(')', $sql);
        self::assertSame(['existing', 5], $bindings);
    }

    public function testBoolean(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar = new PostgreSqlGrammar();
        $subQuery = new QueryBuilder($connection, $grammar);

        $clause = new NotExistsWhereClause($subQuery, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $grammar = new PostgreSqlGrammar();
        $subQuery = new QueryBuilder($connection, $grammar);

        $clause = new NotExistsWhereClause($subQuery);

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
