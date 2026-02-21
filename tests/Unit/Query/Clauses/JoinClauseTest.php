<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\ColumnJoinCondition;
use Fisharebest\Database\Query\Clauses\JoinClause;
use Fisharebest\Database\Query\JoinType;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(JoinClause::class)]
class JoinClauseTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $condition = new ColumnJoinCondition('a.id', 'b.a_id');
        $clause = new JoinClause('users', JoinType::Inner, [$condition]);

        self::assertSame('users', $clause->table);
        self::assertSame(JoinType::Inner, $clause->type);
        self::assertSame([$condition], $clause->conditions);
    }

    public function testDefaultConditions(): void
    {
        $clause = new JoinClause('posts', JoinType::Left);

        self::assertSame([], $clause->conditions);
    }
}
