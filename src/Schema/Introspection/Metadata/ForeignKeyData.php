<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Metadata;

use function strtoupper;

final readonly class ForeignKeyData
{
    public string $name;
    public string $column;
    public string $foreign_table;
    public string $foreign_column;
    public string $on_update;
    public string $on_delete;

    /**
     * @param array<float|int|string|null> $row
     */
    public function __construct(array $row)
    {
        $this->name           = (string) $row['name'];
        $this->column         = (string) $row['column'];
        $this->foreign_table  = (string) $row['foreign_table'];
        $this->foreign_column = (string) $row['foreign_column'];
        $this->on_update      = strtoupper((string) $row['on_update']);
        $this->on_delete      = strtoupper((string) $row['on_delete']);
    }
}
