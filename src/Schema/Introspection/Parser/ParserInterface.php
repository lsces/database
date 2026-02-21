<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Parser;

use Fisharebest\Database\Schema\Introspection\Metadata\ColumnData;
use Fisharebest\Database\Schema\Introspection\Metadata\ForeignKeyData;
use Fisharebest\Database\Schema\Introspection\Metadata\IndexData;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\PrimaryKey;
use NoDiscard;

interface ParserInterface
{
    #[NoDiscard]
    public function parseColumn(ColumnData $column_data): ColumnInterface;

    /**
     * @param list<string> $columns
     */
    #[NoDiscard]
    public function parsePrimaryKey(array $columns, string|null $name = null): PrimaryKey|null;

    /**
     * @param non-empty-array<int, IndexData> $data
     */
    #[NoDiscard]
    public function parseIndex(array $data): Index;

    /**
     * @param non-empty-array<int, ForeignKeyData> $data
     */
    #[NoDiscard]
    public function parseForeignKey(array $data): ForeignKey;

    #[NoDiscard]
    public function parseDefault(string $default): float|int|string|null;
}
