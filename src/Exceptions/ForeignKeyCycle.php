<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Exceptions;

use Fisharebest\Database\Schema\Table;
use InvalidArgumentException;
use LogicException;
use NoDiscard;

use function array_map;
use function implode;
use function sort;
use function sprintf;

final class ForeignKeyCycle extends LogicException
{
    /** @var list<Table> */
    private array $tables;

    /**
     * @param array<Table> $tables
     */
    public function __construct(array $tables)
    {
        if (!array_is_list($tables)) {
            throw new InvalidArgumentException('Tables must be a list.');
        }

        $this->tables = $tables;

        $list = array_map(static fn (Table $table): string => $table->getName(), $tables);
        sort($list);

        parent::__construct(sprintf('Foreign key cycle detected in tables: %s', implode(', ', $list)));
    }

    /**
     * @return list<Table>
     */
    #[NoDiscard]
    public function getTables(): array
    {
        return $this->tables;
    }
}
