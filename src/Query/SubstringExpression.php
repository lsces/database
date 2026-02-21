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

final readonly class SubstringExpression implements Expression
{
    public function __construct(
        private Expression|string $column,
        private Expression $start,
        private Expression $length,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        $column = $this->column instanceof Expression
            ? $this->column->compile($grammar, $aliases)
            : $grammar->wrapColumn($this->column, $aliases);
        $start  = $this->start->compile($grammar, $aliases);
        $length = $this->length->compile($grammar, $aliases);

        return $grammar->compileSubstring($column, $start, $length);
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        $bindings = $this->column instanceof Expression ? $this->column->getBindings() : [];

        return [...$bindings, ...$this->start->getBindings(), ...$this->length->getBindings()];
    }
}
