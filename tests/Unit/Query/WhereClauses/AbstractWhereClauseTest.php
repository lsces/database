<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\WhereClauses;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\WhereClauses\AbstractWhereClause;
use NoDiscard;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(AbstractWhereClause::class)]
class AbstractWhereClauseTest extends AbstractTestCase
{
    public function testDefaultBoolean(): void
    {
        $clause = new readonly class extends AbstractWhereClause {
            #[NoDiscard]
            #[Override]
            public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
            {
                return '1 = 1';
            }
        };

        self::assertSame(LogicalOperator::And, $clause->boolean());
    }

    public function testCustomBoolean(): void
    {
        $clause = new readonly class (LogicalOperator::Or) extends AbstractWhereClause {
            #[NoDiscard]
            #[Override]
            public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
            {
                return '1 = 1';
            }
        };

        self::assertSame(LogicalOperator::Or, $clause->boolean());
    }
}
