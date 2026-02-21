<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\HavingClauses;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\LogicalOperator;
use NoDiscard;
use Override;

use function array_merge;

final readonly class RawHavingClause extends AbstractHavingClause
{
    /**
     * @param array<float|int|string|null> $bindings
     */
    public function __construct(
        public string $sql,
        public array $bindings = [],
        LogicalOperator $boolean = LogicalOperator::And,
    ) {
        parent::__construct($boolean);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(GrammarInterface $grammar, array &$bindings, array $aliases = []): string
    {
        $bindings = array_merge($bindings, array_values($this->bindings));

        return $this->sql;
    }
}
