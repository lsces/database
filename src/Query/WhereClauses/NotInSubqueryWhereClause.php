<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\WhereClauses;

use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\QueryBuilder;
use NoDiscard;
use Override;

final readonly class NotInSubqueryWhereClause extends AbstractWhereClause
{
    public function __construct(
        public Expression|string $column,
        public QueryBuilder $query,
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

        $sub_sql = $this->query->toSql();
        $bindings = array_merge($bindings, $this->query->getBindings());

        return sprintf('%s NOT IN (%s)', $column, $sub_sql);
    }
}
