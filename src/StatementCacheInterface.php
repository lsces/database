<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use PDOStatement;

/**
 * Stores idle statements belonging to a single PDO connection.
 */
interface StatementCacheInterface
{
    public function put(string $sql, PDOStatement $statement): void;

    public function take(string $sql): PDOStatement|null;
}
