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
use Fisharebest\Database\Query\WhereClauses\NotInSubqueryWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(NotInSubqueryWhereClause::class)]
class NotInSubqueryWhereClauseTest extends AbstractTestCase
{
    public function testToSqlWithSubquery(): void
    {
        $grammar = new PostgreSqlGrammar();
        $connection = $this->createStub(ConnectionInterface::class);
        $subquery = (new QueryBuilder($connection, $grammar))
            ->select('id')->from('blocked_users')->whereEqual('blocked', 1);

        $clause = new NotInSubqueryWhereClause('user_id', $subquery);
        $bindings = ['existing'];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"user_id" NOT IN (SELECT "id" FROM "blocked_users" WHERE "blocked" = ?)', $sql);
        self::assertSame(['existing', 1], $bindings);
    }

    public function testBoolean(): void
    {
        $grammar = new PostgreSqlGrammar();
        $connection = $this->createStub(ConnectionInterface::class);
        $subquery = (new QueryBuilder($connection, $grammar))->from('blocked_users')->select('id');
        $clause = new NotInSubqueryWhereClause('user_id', $subquery, LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
