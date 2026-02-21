<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Closure;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;

final readonly class SearchedCaseExpression implements Expression
{
    /**
     * @param array<array{QueryBuilder, CaseValue}> $branches
     */
    public function __construct(
        private ConnectionInterface $connection,
        private GrammarInterface $grammar,
        private array $branches,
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

        $sql = 'CASE';

        foreach ($this->branches as [$condition, $result]) {
            $bindings = [];
            $predicate = $grammar->compileNestedWhereGroup($condition, $bindings, $aliases);
            $sql .= ' WHEN ' . $predicate . ' THEN ' . $result->compile($grammar, $aliases);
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
        $bindings = [];

        foreach ($this->branches as [$condition, $result]) {
            $predicate_bindings = [];
            $sql = $this->grammar->compileNestedWhereGroup($condition, $predicate_bindings);
            if ($sql === '') {
                throw new InvalidArgumentException('CASE WHEN condition must not be empty');
            }
            $bindings = [...$bindings, ...$predicate_bindings, ...$result->getBindings()];
        }

        return [...$bindings, ...($this->otherwise?->getBindings() ?? [])];
    }

    #[NoDiscard]
    public function otherwise(Expression|float|int|string|null $result): self
    {
        return new self($this->connection, $this->grammar, $this->branches, new CaseValue($result));
    }

    /**
     * @param Closure(QueryBuilder): QueryBuilder $condition
     */
    #[NoDiscard]
    public function when(Closure $condition, Expression|float|int|string|null $result): self
    {
        $query = $condition(new QueryBuilder($this->connection, $this->grammar));

        $query->validateCaseCondition();

        return new self(
            $this->connection,
            $this->grammar,
            [...$this->branches, [$query, new CaseValue($result)]],
            $this->otherwise,
        );
    }
}
