<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use NoDiscard;

interface ValueObjectInterface
{
    #[NoDiscard]
    public function equals(self $other): bool;

    #[NoDiscard]
    public function notEquals(self $other): bool;
}
