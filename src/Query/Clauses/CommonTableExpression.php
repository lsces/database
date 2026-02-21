<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Clauses;

use Fisharebest\Database\Query\Compilable;
use InvalidArgumentException;

final readonly class CommonTableExpression
{
    /** @var list<string>|null */
    public array|null $columns;

    /**
     * @param array<string>|null $columns
     */
    public function __construct(
        public string $name,
        public Compilable $query,
        array|null $columns,
        public bool $recursive,
    ) {
        if ($columns !== null && !array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }

        $this->columns = $columns;
    }
}
