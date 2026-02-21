<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use NoDiscard;

/**
 * Implemented by any object that can produce a SQL fragment and bindings.
 * Allows Expression and QueryBuilder (as subquery) to be used interchangeably
 * in select/where/join positions.
 */
interface Compilable
{
    #[NoDiscard]
    public function toSql(): string;

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    public function getBindings(): array;
}
