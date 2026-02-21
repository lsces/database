<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\NotNullWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NotNullWhereClause::class)]
class NotNullWhereClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $clause = new NotNullWhereClause('email');
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"email" IS NOT NULL', $sql);
        self::assertSame([], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new NotNullWhereClause('x', LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new NotNullWhereClause('x');

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
