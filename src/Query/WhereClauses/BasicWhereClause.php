<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\WhereClauses;

use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\ComparisonOperator;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;
use Override;

final readonly class BasicWhereClause extends AbstractWhereClause
{
    public function __construct(
        public Expression|string $column,
        public ComparisonOperator $operator,
        public Expression|float|int|string $value,
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        parent::__construct($boolean);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
    {
        $column = $this->column instanceof Expression
            ? $this->column->compile($grammar, $aliases)
            : $grammar->wrapColumn($this->column, $aliases);

        if ($this->column instanceof Expression) {
            $bindings = [...$bindings, ...$this->column->getBindings()];
        }

        if ($this->value instanceof Expression) {
            $bindings = [...$bindings, ...$this->value->getBindings()];

            return sprintf('%s %s %s', $column, $this->operator->value, $this->value->compile($grammar, $aliases));
        }

        $bindings[] = $this->value;

        return sprintf('%s %s ?', $column, $this->operator->value);
    }
}
