<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\RawExpression;
use SortDirection;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ColumnOrderClause::class)]
class ColumnOrderClauseTest extends AbstractTestCase
{
    public function testWithStringColumn(): void
    {
        self::assertSame([SortDirection::Ascending, SortDirection::Descending], SortDirection::cases());

        $clause = new ColumnOrderClause('name', SortDirection::Ascending);

        self::assertSame('name', $clause->column);
        self::assertSame(SortDirection::Ascending, $clause->direction);
    }

    public function testWithExpression(): void
    {
        $expr = new RawExpression('LOWER(name)');
        $clause = new ColumnOrderClause($expr, SortDirection::Descending);

        self::assertSame($expr, $clause->column);
        self::assertSame(SortDirection::Descending, $clause->direction);
    }
}
