<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use NoDiscard;
use Override;

/**
 * Wraps a bound parameter value to distinguish it from a column name.
 * Used where a literal value must appear in a position that expects a column.
 *
 * Null is deliberately not accepted: `col = NULL` is never true in SQL, so a
 * null-valued equality is always a mistake. This mirrors `whereEqual()`, which
 * also rejects null; use an explicit `IS NULL` predicate for null comparisons.
 */
final readonly class Value implements Expression
{
    public function __construct(
        public float|int|string $value,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        return '?';
    }

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return [$this->value];
    }
}
