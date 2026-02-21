<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

enum Action: string
{
    case NoAction = 'NO ACTION'; // Not supported by MySQL, treated the same as RESTRICT
    case Restrict = 'RESTRICT'; // Not supported by SQL-Server
    case Cascade = 'CASCADE';
    case SetNull = 'SET NULL';
    case SetDefault = 'SET DEFAULT'; // Not supported by MySQL
}
