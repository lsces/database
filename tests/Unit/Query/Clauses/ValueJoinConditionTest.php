<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Clauses;

use Fisharebest\Database\Query\Clauses\JoinCondition;
use Fisharebest\Database\Query\Clauses\ValueJoinCondition;
use Fisharebest\Database\Query\Value;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ValueJoinCondition::class)]
class ValueJoinConditionTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $value = new Value(42);
        $condition = new ValueJoinCondition('users.type', $value);

        self::assertSame('users.type', $condition->left);
        self::assertSame($value, $condition->value);
    }

    public function testImplementsJoinCondition(): void
    {
        $condition = new ValueJoinCondition('col', new Value('test'));

        self::assertInstanceOf(JoinCondition::class, $condition);
    }
}
