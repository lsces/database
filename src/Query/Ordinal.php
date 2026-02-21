<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use InvalidArgumentException;

final readonly class Ordinal
{
    public function __construct(
        public int $position,
    ) {
        if ($position < 1) {
            throw new InvalidArgumentException('ORDER BY ordinal must be greater than zero');
        }
    }
}
