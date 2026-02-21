<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Clauses;

use Fisharebest\Database\Query\JoinType;

final readonly class JoinClause
{
    /**
     * @param array<JoinCondition> $conditions
     */
    public function __construct(
        public string $table,
        public JoinType $type,
        public array $conditions = [],
    ) {
    }
}
