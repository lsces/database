<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Exceptions;

use Fisharebest\Database\Driver;

/**
 * Thrown when the grammar does not support a requested feature on the active engine.
 * e.g. REGEX on SQL Server.
 */
final class UnsupportedFeatureException extends DatabaseException
{
    public function __construct(string $feature, Driver $driver)
    {
        $message = sprintf('%s is not supported on %s', $feature, $driver->value);

        parent::__construct($message);
    }
}
