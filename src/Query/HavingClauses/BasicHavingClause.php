<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\HavingClauses;

use Fisharebest\Database\Query\ComparisonOperator;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;
use Override;

use function sprintf;

final readonly class BasicHavingClause extends AbstractHavingClause
{
    public function __construct(
        public Expression|string $column,
        public ComparisonOperator $operator,
        public Expression|float|int|string|null $value,
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        parent::__construct($boolean);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
    {
        if ($this->column instanceof Expression) {
            $column = $this->column->compile($grammar, $aliases);
            $bindings = [...$bindings, ...$this->column->getBindings()];
        } else {
            $column = $grammar->wrapColumn($this->column, $aliases);
        }

        if ($this->value instanceof Expression) {
            $bindings = [...$bindings, ...$this->value->getBindings()];

            return sprintf('%s %s %s', $column, $this->operator->value, $this->value->compile($grammar, $aliases));
        }

        $bindings[] = $this->value;

        return sprintf('%s %s ?', $column, $this->operator->value);
    }
}
