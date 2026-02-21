<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Metadata;

final readonly class ColumnData
{
    public string $name;
    public string $type;
    public string|null $default;
    public bool $not_null;
    public bool $auto_increment;

    /**
     * @param array<float|int|string|null> $row
     */
    public function __construct(array $row)
    {
        $this->name           = (string) $row['name'];
        $this->type           = (string) $row['type'];
        $this->default        = $row['default'] === null ? null : (string) $row['default'];
        $this->not_null       = (bool) $row['not_null'];
        $this->auto_increment = (bool) $row['auto_increment'];
    }
}
