<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\HavingClauses;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\HavingClauses\AbstractHavingClause;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractHavingClause::class)]
class AbstractHavingClauseTest extends AbstractTestCase
{
    public function testDefaultBoolean(): void
    {
        $clause = new readonly class extends AbstractHavingClause {
            #[Override]
            #[NoDiscard]
            public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
            {
                return '1 = 1';
            }
        };

        self::assertSame(LogicalOperator::And, $clause->boolean());
    }

    public function testCustomBoolean(): void
    {
        $clause = new readonly class (LogicalOperator::Or) extends AbstractHavingClause {
            #[Override]
            #[NoDiscard]
            public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
            {
                return '1 = 1';
            }
        };

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }
}
