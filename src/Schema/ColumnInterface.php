<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use NoDiscard;

interface ColumnInterface extends ValueObjectInterface
{
    #[NoDiscard]
    public function getName(): string;

    #[NoDiscard]
    public function getDefault(): float|int|string|null;

    #[NoDiscard]
    public function null(): self;

    #[NoDiscard]
    public function notNull(): self;

    #[NoDiscard]
    public function isNotNull(): bool;

    #[NoDiscard]
    public function isNull(): bool;
}
