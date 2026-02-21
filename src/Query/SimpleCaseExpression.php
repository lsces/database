<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use LogicException;
use NoDiscard;
use Override;

final readonly class SimpleCaseExpression implements Expression
{
    /**
     * @param array<array{CaseValue, CaseValue}> $branches
     */
    public function __construct(
        private Expression|string $column,
        private array $branches = [],
        private CaseValue|null $otherwise = null,
    ) {
    }

    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        if ($this->branches === []) {
            throw new LogicException('CASE requires at least one WHEN');
        }

        $column = $this->column instanceof Expression
            ? (new CaseValue($this->column))->compile($grammar, $aliases)
            : $grammar->wrapColumn($this->column, $aliases);
        $sql = 'CASE ' . $column;

        foreach ($this->branches as [$condition, $result]) {
            $sql .= ' WHEN ' . $condition->compile($grammar, $aliases)
                . ' THEN ' . $result->compile($grammar, $aliases);
        }

        if ($this->otherwise !== null) {
            $sql .= ' ELSE ' . $this->otherwise->compile($grammar, $aliases);
        }

        return $sql . ' END';
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        $bindings = $this->column instanceof Expression ? $this->column->getBindings() : [];

        foreach ($this->branches as [$condition, $result]) {
            $bindings = [...$bindings, ...$condition->getBindings(), ...$result->getBindings()];
        }

        return [...$bindings, ...($this->otherwise?->getBindings() ?? [])];
    }

    #[NoDiscard]
    public function otherwise(Expression|float|int|string|null $result): self
    {
        return new self($this->column, $this->branches, new CaseValue($result));
    }

    #[NoDiscard]
    public function when(
        Expression|float|int|string|null $value,
        Expression|float|int|string|null $result,
    ): self {
        return new self(
            $this->column,
            [...$this->branches, [new CaseValue($value), new CaseValue($result)]],
            $this->otherwise,
        );
    }
}
