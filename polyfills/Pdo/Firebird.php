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
    class Firebird extends PDO
    {
    }
}
