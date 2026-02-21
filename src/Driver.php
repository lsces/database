<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

enum Driver: string
{
    case MySQL      = 'mysql';
    case MariaDB    = 'mariadb';
    case PostgreSQL = 'pgsql';
    case SQLite     = 'sqlite';
    case SqlServer  = 'sqlsrv';
    case Firebird   = 'firebird';
}
