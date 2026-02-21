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
use NoDiscard;
use Override;

final readonly class NotInWhereClause extends AbstractWhereClause
{
    /**
     * @param array<float|int|string|null> $values
     */
    public function __construct(
        public Expression|string $column,
        public array $values,
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        parent::__construct($boolean);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
    {
        $values = array_values($this->values);

        if ($values === []) {
            return '1 = 1';
        }

        if ($this->column instanceof Expression) {
            $column = $this->column->compile($grammar, $aliases);
            $bindings = [...$bindings, ...$this->column->getBindings()];
        } else {
            $column = $grammar->wrapColumn($this->column, $aliases);
        }

        $bindings = array_merge($bindings, $values);
        $placeholders = implode(', ', array_map(static fn (mixed $x): string => '?', $values));

        return sprintf(
            '%s NOT IN (%s)',
            $column,
            $placeholders,
        );
    }
}
