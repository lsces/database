<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Parser;

use Fisharebest\Database\Schema\Action;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\DatetimeType;
use Fisharebest\Database\Schema\FloatType;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Introspection\Metadata\ColumnData;
use Fisharebest\Database\Schema\Introspection\Metadata\ForeignKeyData;
use Fisharebest\Database\Schema\Introspection\Metadata\IndexData;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\VarcharType;
use NoDiscard;
use Override;

use function array_column;
use function is_numeric;
use function is_string;
use function preg_match;
use function strtr;

readonly class Parser implements ParserInterface
{
    #[NoDiscard]
    #[Override]
    public function parseColumn(ColumnData $column_data): ColumnInterface
    {
        $name           = $column_data->name;
        $type           = $column_data->type;
        $not_null       = $column_data->not_null;
        $auto_increment = $column_data->auto_increment;

        $default = $column_data->default === null
            ? null
            : $this->parseDefault(default: $column_data->default);

        if ($type === 'INTEGER') {
            return new IntegerType(
                name: $name,
                default: is_numeric($default) ? (int) $default : null,
                auto_increment: $auto_increment,
                not_null: $not_null
            );
        }

        if (preg_match('/VARCHAR\((\d+)\)/', $type, $match) === 1) {
            return new VarcharType(
                name: $name,
                length: (int) $match[1],
                default: is_string($default) ? $default : null,
                not_null: $not_null,
            );
        }

        if ($type === 'TEXT') {
            return new TextType(
                name: $name,
                not_null: $not_null
            );
        }

        if ($type === 'DOUBLE') {
            return new FloatType(
                name: $name,
                default: is_numeric($default) ? (float) $default : null,
                not_null: $not_null,
            );
        }

        if ($type === 'DATETIME') {
            return new DatetimeType(
                name: $name,
                not_null: $not_null,
            );
        }

        return new UnsupportedType(
            name: $name,
            type: $type,
        );
    }

    /**
     * @param list<string> $columns
     */
    #[NoDiscard]
    #[Override]
    public function parsePrimaryKey(array $columns, string|null $name = null): PrimaryKey|null
    {
        if ($columns === []) {
            return null;
        }

        return new PrimaryKey(columns: $columns, name: $name);
    }

    /**
     * @param non-empty-array<int, IndexData> $data
     */
    #[NoDiscard]
    #[Override]
    public function parseIndex(array $data): Index
    {
        return new Index(
            name: $data[0]->name,
            columns: array_column($data, 'column'),
            unique: $data[0]->unique,
        );
    }

    /**
     * @param non-empty-array<int, ForeignKeyData> $data
     */
    #[NoDiscard]
    #[Override]
    public function parseForeignKey(array $data): ForeignKey
    {
        return new ForeignKey(
            name: $data[0]->name,
            columns: array_column($data, 'column'),
            foreign_table: $data[0]->foreign_table,
            foreign_columns: array_column($data, 'foreign_column'),
            on_update: Action::from($data[0]->on_update),
            on_delete: Action::from($data[0]->on_delete),
        );
    }

    #[NoDiscard]
    #[Override]
    public function parseDefault(string $default): float|int|string|null
    {
        if (strtoupper($default) === 'NULL') {
            return null;
        }

        if (preg_match("/^'(.*)'$/", $default, $match) === 1) {
            return strtr($match[1], ["''" => "'"]);
        }

        if (is_numeric($default)) {
            if (preg_match('/[.eE]/', $default) === 1) {
                return (float) $default;
            }

            return (int) $default;
        }

        // An expression that we don't support, such as 'current_timestamp()'.
        return $default;
    }
}
