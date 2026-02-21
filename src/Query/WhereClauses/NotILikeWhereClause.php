<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\WhereClauses;

use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;
use Override;

/**
 * A case-insensitive NOT LIKE predicate (ILIKE).
 */
final readonly class NotILikeWhereClause extends AbstractWhereClause
{
    public function __construct(
        public Expression|string $column,
        public Expression|string $value,
        public string $escape,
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
            $value    = $this->value->compile($grammar, $aliases);
        } else {
            $bindings[] = $this->value;
            $value      = '?';
        }

        $bindings[] = $this->escape;

        return $grammar->compileNotLike($column, $value, '?', CaseSensitivity::Insensitive);
    }
}
