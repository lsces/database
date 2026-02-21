<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

enum JoinType: string
{
    case Inner = 'INNER';
    case Left = 'LEFT';
    case Cross = 'CROSS';
}
