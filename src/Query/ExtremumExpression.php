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

use function array_map;
use function array_merge;
use function array_values;

/**
 * GREATEST() / LEAST(), compiled by the grammar (Firebird calls them MAXVALUE() / MINVALUE()).
 */
final readonly class ExtremumExpression implements Expression
{
    /**
     * @param array<int,Expression|string> $arguments Column names (strings) or expressions
     */
    public function __construct(
        public bool $greatest,
        public array $arguments,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        $parts = array_values(array_map(
            static fn (Expression|string $arg): string => $arg instanceof Expression
                ? $arg->compile($grammar, $aliases)
                : $grammar->wrapColumn($arg, $aliases),
            $this->arguments,
        ));

        return $this->greatest ? $grammar->compileGreatest($parts) : $grammar->compileLeast($parts);
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        $bindings = [];

        foreach ($this->arguments as $arg) {
            if ($arg instanceof Expression) {
                $bindings = array_merge($bindings, $arg->getBindings());
            }
        }

        return $bindings;
    }
}
