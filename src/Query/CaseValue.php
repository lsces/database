<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;

final readonly class CaseValue
{
    public function __construct(
        private Expression|float|int|string|null $value,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    public function compile(GrammarInterface $grammar, array $aliases): string
    {
        if ($this->value instanceof Expression) {
            if ($this->value instanceof Value) {
                return $grammar->compileCaseLiteral($this->value->value);
            }

            if (
                $this->value instanceof RawExpression && $this->value->sql === '?'
                && count($this->value->bindings) === 1 && $this->value->bindings[0] !== null
            ) {
                return $grammar->compileCaseLiteral($this->value->bindings[0]);
            }

            return $this->value->compile($grammar, $aliases);
        }

        if ($this->value === null) {
            return 'NULL';
        }

        return $grammar->compileCaseLiteral($this->value);
    }

    /**
     * @return list<float|int|string|null>
     */
    public function getBindings(): array
    {
        if ($this->value instanceof Expression) {
            return $this->value->getBindings();
        }

        return $this->value === null ? [] : [$this->value];
    }
}
