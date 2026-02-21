<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\CommonTableExpression;
use Fisharebest\Database\Query\Compilable;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(CommonTableExpression::class)]
class CommonTableExpressionTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $query = $this->createStub(Compilable::class);
        $cte = new CommonTableExpression('cte_name', $query, ['id', 'name'], true);

        self::assertSame('cte_name', $cte->name);
        self::assertSame($query, $cte->query);
        self::assertSame(['id', 'name'], $cte->columns);
        self::assertTrue($cte->recursive);
    }

    public function testWithNullColumns(): void
    {
        $query = $this->createStub(Compilable::class);
        $cte = new CommonTableExpression('totals', $query, null, false);

        self::assertNull($cte->columns);
        self::assertFalse($cte->recursive);
    }
}
