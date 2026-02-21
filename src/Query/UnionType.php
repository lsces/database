<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

enum UnionType: string
{
    case Distinct = 'UNION';
    case All = 'UNION ALL';
}
