<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\ColumnJoinCondition;
use Fisharebest\Database\Query\Clauses\JoinCondition;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ColumnJoinCondition::class)]
class ColumnJoinConditionTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $condition = new ColumnJoinCondition('users.id', 'posts.user_id');

        self::assertSame('users.id', $condition->left);
        self::assertSame('posts.user_id', $condition->right);
    }

    public function testImplementsJoinCondition(): void
    {
        $condition = new ColumnJoinCondition('a', 'b');

        self::assertInstanceOf(JoinCondition::class, $condition);
    }
}
