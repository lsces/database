<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Pdo;

use PDO;

if (PHP_VERSION_ID < 80400) {
    /** @api */
    class Sqlite extends PDO
    {
        public function createFunction(
            string $function_name,
            callable $callable,
            int $num_args,
            int $flags = 0,
        ): bool {
            return $this->sqliteCreateFunction($function_name, $callable, $num_args, $flags);
        }
    }
}
