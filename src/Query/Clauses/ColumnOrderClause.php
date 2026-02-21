<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Clauses;

use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Ordinal;
use SortDirection;

final readonly class ColumnOrderClause
{
    public function __construct(
        public Expression|Ordinal|string $column,
        public SortDirection $direction,
    ) {
    }
}
