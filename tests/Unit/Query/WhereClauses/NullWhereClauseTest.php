<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\NullWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(NullWhereClause::class)]
class NullWhereClauseTest extends AbstractTestCase
{
    public function testToSql(): void
    {
        $clause = new NullWhereClause('deleted_at');
        $grammar = new PostgreSqlGrammar();
        $bindings = [];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('"deleted_at" IS NULL', $sql);
        self::assertSame([], $bindings);
    }

    public function testBoolean(): void
    {
        $clause = new NullWhereClause('x', LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsWhereClause(): void
    {
        $clause = new NullWhereClause('x');

        self::assertInstanceOf(WhereClause::class, $clause);
    }
}
