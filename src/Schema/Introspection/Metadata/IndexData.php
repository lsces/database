<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Metadata;

final readonly class IndexData
{
    public string $name;
    public string $column;
    public bool $unique;

    /**
     * @param array<float|int|string|null> $row
     */
    public function __construct(array $row)
    {
        $this->name   = (string) $row['name'];
        $this->column = (string) $row['column'];
        $this->unique = (bool) $row['unique'];
    }
}
