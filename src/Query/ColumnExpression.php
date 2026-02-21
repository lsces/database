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

final readonly class ColumnExpression implements Expression
{
    public function __construct(
        public string $column,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        return $grammar->wrapColumn($this->column, $aliases);
    }

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return [];
    }
}
