<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Clauses;

final readonly class ColumnJoinCondition implements JoinCondition
{
    public function __construct(
        public string $left,
        public string $right,
    ) {
    }
}
