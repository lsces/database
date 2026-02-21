<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Clauses;

use Fisharebest\Database\Query\Compilable;
use Fisharebest\Database\Query\UnionType;

final readonly class UnionClause
{
    public function __construct(
        public Compilable $query,
        public UnionType $type,
    ) {
    }
}
