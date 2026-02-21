<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use InvalidArgumentException;
use NoDiscard;
use Override;

/**
 * A raw SQL expression that will not be quoted or parameterised.
 * Used in select(), whereRaw(), orderBy(), havingRaw().
 */
final readonly class RawExpression implements Expression, Compilable
{
    /** @var list<float|int|string|null> */
    public array $bindings;

    /**
     * @param string                         $sql      The raw SQL expression
     * @param array<float|int|string|null> $bindings Parameter bindings for placeholders in the expression
     */
    public function __construct(
        public string $sql,
        array $bindings = [],
    ) {
        if (!array_is_list($bindings)) {
            throw new InvalidArgumentException('Bindings must be a list.');
        }

        $this->bindings = $bindings;
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        return $this->sql;
    }

    #[NoDiscard]
    #[Override]
    public function toSql(): string
    {
        return $this->sql;
    }

    /**
     * @return list<float|int|string|null>
     */
    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return $this->bindings;
    }
}
