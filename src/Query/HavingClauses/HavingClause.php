<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\HavingClauses;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;

interface HavingClause
{
    #[NoDiscard]
    public function boolean(): LogicalOperator;

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string;
}
