<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\WhereClauses;

use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use InvalidArgumentException;
use NoDiscard;
use Override;

final readonly class NotBetweenWhereClause extends AbstractWhereClause
{
    public function __construct(
        public Expression|string $column,
        public float|int|string $lower,
        public float|int|string $upper,
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        if (get_debug_type($this->lower) !== get_debug_type($this->upper)) {
            throw new InvalidArgumentException('Between range boundaries must have the same type.');
        }

        if ($lower > $upper) {
            throw new InvalidArgumentException('Lower boundary greater than upper boundary.');
        }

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

        $bindings[] = $this->lower;
        $bindings[] = $this->upper;

        return sprintf('%s NOT BETWEEN ? AND ?', $column);
    }
}
