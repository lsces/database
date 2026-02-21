<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use NoDiscard;

/**
 * An expression that can produce a SQL fragment using a grammar for proper quoting.
 */
interface Expression
{
    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    public function compile(GrammarInterface $grammar, array $aliases = []): string;

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    public function getBindings(): array;
}
