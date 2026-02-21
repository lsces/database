<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\HavingClauses;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use Fisharebest\Database\Query\QueryBuilder;
use NoDiscard;
use Override;

use function sprintf;

final readonly class NestedHavingClause extends AbstractHavingClause
{
    public function __construct(
        public QueryBuilder $query,
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        parent::__construct($boolean);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
    {
        $inner = $grammar->compileNestedHavingGroup($this->query, $bindings, $aliases);

        return sprintf('(%s)', $inner);
    }
}
