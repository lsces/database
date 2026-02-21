<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Exceptions;

use Throwable;

/**
 * Thrown when a query fails (syntax error, constraint violation, etc.).
 */
final class QueryException extends DatabaseException
{
    /**
     * @param string                        $sql      The SQL that caused the error
     * @param array<float|int|string|null> $bindings The parameter bindings
     * @param Throwable                     $previous The underlying PDO exception
     */
    public function __construct(
        public readonly string $sql,
        public readonly array $bindings,
        Throwable $previous,
    ) {
        parent::__construct($previous->getMessage(), 0, $previous);
    }
}
