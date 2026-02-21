<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\UnionClause;
use Fisharebest\Database\Query\Compilable;
use Fisharebest\Database\Query\UnionType;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(UnionClause::class)]
class UnionClauseTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $query = $this->createStub(Compilable::class);
        $clause = new UnionClause($query, UnionType::All);

        self::assertSame($query, $clause->query);
        self::assertSame(UnionType::All, $clause->type);
    }

    public function testUnionDistinct(): void
    {
        $query = $this->createStub(Compilable::class);
        $clause = new UnionClause($query, UnionType::Distinct);

        self::assertSame(UnionType::Distinct, $clause->type);
    }
}
