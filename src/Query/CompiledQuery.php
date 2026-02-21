<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

/**
 * The output of grammar compilation: a SQL string and ordered bindings.
 * Passed directly to Connection::select/insert/update/delete.
 */
final readonly class CompiledQuery
{
    /**
     * @param string                      $sql      The compiled SQL string with ? placeholders
     * @param list<float|int|string|null> $bindings The parameter values in positional order
     */
    public function __construct(
        public string $sql,
        public array $bindings = [],
    ) {
    }
}
