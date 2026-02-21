<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\FromSubClause;
use Fisharebest\Database\Query\Compilable;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(FromSubClause::class)]
class FromSubClauseTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $query = $this->createStub(Compilable::class);
        $clause = new FromSubClause($query, 'subquery');

        self::assertSame($query, $clause->query);
        self::assertSame('subquery', $clause->alias);
    }
}
