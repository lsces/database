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

final readonly class AliasedExpression implements Expression
{
    public function __construct(
        public Expression|string $expression,
        public string $alias,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        $sql = $this->expression instanceof Expression
            ? $this->expression->compile($grammar, $aliases)
            : $grammar->wrapColumn($this->expression, $aliases);

        return $sql . ' AS ' . $grammar->quoteIdentifier($this->alias);
    }

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return $this->expression instanceof Expression ? $this->expression->getBindings() : [];
    }
}
