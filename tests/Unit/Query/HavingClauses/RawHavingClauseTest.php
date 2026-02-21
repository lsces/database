<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\HavingClauses;

use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\HavingClauses\HavingClause;
use Fisharebest\Database\Query\HavingClauses\RawHavingClause;
use Fisharebest\Database\Query\LogicalOperator;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(RawHavingClause::class)]
class RawHavingClauseTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $clause = new RawHavingClause('COUNT(*) > ?', [5]);

        self::assertSame('COUNT(*) > ?', $clause->sql);
        self::assertSame([5], $clause->bindings);
    }

    public function testToSqlMergesBindings(): void
    {
        $clause   = new RawHavingClause('COUNT(*) > ?', [5]);
        $grammar  = new PostgreSqlGrammar();
        $bindings = ['existing'];

        $sql = $clause->toSql($grammar, $bindings);

        self::assertSame('COUNT(*) > ?', $sql);
        self::assertSame(['existing', 5], $bindings);
    }

    public function testDefaultBindings(): void
    {
        $clause = new RawHavingClause('COUNT(*) > 0');

        self::assertSame('COUNT(*) > 0', $clause->sql);
        self::assertSame([], $clause->bindings);
    }

    public function testBoolean(): void
    {
        $clause = new RawHavingClause('1 = 1', [], LogicalOperator::Or);

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }

    public function testImplementsHavingClause(): void
    {
        $clause = new RawHavingClause('1 = 1');

        self::assertInstanceOf(HavingClause::class, $clause);
    }
}
