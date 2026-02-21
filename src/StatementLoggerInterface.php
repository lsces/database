<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use Fisharebest\Database\Exceptions\QueryException;

/**
 * Receives completed SQL executions, including failures.
 */
interface StatementLoggerInterface
{
    /**
     * @param list<float|int|string|null> $bindings
     * @param float                       $duration Elapsed execution time in seconds, excluding result fetching
     */
    public function log(string $sql, array $bindings, float $duration, QueryException|null $error): void;
}
