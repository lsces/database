<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Parser;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Introspection\Metadata\ColumnData;
use Fisharebest\Database\Schema\Introspection\Metadata\ForeignKeyData;
use Fisharebest\Database\Schema\Introspection\Metadata\IndexData;
use Fisharebest\Database\Schema\Introspection\Parser\Parser;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\UnsupportedType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Parser::class)]
class ParserTest extends AbstractTestCase
{
    /**
     * @return array<int, array{0:ColumnData,1:ColumnInterface}>
     */
    public static function parseColumnProvider(): array
    {
        return [
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'INTEGER',
                    'not_null'       => 0,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::integer(name: 'col'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'INTEGER',
                    'not_null'       => 0,
                    'default'        => 123,
                    'auto_increment' => 0,
                ]),
                DB::integer(name: 'col')->default(default: 123),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'INTEGER',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::integer(name: 'col')->notNull(),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'INTEGER',
                    'not_null'       => 1,
                    'default'        => 123,
                    'auto_increment' => 0,
                ]),
                DB::integer(name: 'col')->notNull()->default(default: 123),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'INTEGER',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 1,
                ]),
                DB::integer(name: 'col')->notNull()->autoIncrement(),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DOUBLE',
                    'not_null'       => 0,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::float(name: 'col'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DOUBLE',
                    'not_null'       => 0,
                    'default'        => 123,
                    'auto_increment' => 0,
                ]),
                DB::float(name: 'col')->default(default: 123),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DOUBLE',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::float(name: 'col')->notNull(),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DOUBLE',
                    'not_null'       => 1,
                    'default'        => 123,
                    'auto_increment' => 0,
                ]),
                DB::float(name: 'col')->notNull()->default(default: 123),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 0,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 0,
                    'default'        => 'foo',
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32)->default(default: 'foo'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32)->notNull(),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 1,
                    'default'        => 'foo',
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32)->notNull()->default(default: 'foo'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 0,
                    'default'        => '',
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32)->default(default: ''),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'VARCHAR(32)',
                    'not_null'       => 0,
                    'default'        => "''",
                    'auto_increment' => 0,
                ]),
                DB::varchar(name: 'col', length: 32)->default(default: ''),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DATETIME',
                    'not_null'       => 0,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::datetime(name: 'col'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'DATETIME',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::datetime(name: 'col')->notNull(),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'TEXT',
                    'not_null'       => 0,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::text(name: 'col'),
            ],
            [
                new ColumnData(row: [
                    'name'           => 'col',
                    'type'           => 'TEXT',
                    'not_null'       => 1,
                    'default'        => null,
                    'auto_increment' => 0,
                ]),
                DB::text(name: 'col')->notNull(),
            ],
        ];
    }

    #[DataProvider('parseColumnProvider')]
    public function testParseColumn(ColumnData $column_data, ColumnInterface $column): void
    {
        $parser = new Parser();

        self::assertTrue($parser->parseColumn(column_data: $column_data)->equals(other: $column));
    }

    public function testParseUnsupportedColumn(): void
    {
        $parser = new Parser();

        $column_data = new ColumnData(row: [
            'name'           => 'col',
            'type'           => 'UUID',
            'not_null'       => 1,
            'default'        => null,
            'auto_increment' => 0,
        ]);

        self::assertInstanceOf(UnsupportedType::class, $parser->parseColumn($column_data));
    }

    public function testFloatDefaultForIntegerColumn(): void
    {
        $parser = new Parser();

        $column_data = new ColumnData(row: [
            'name'           => 'col',
            'type'           => 'INTEGER',
            'not_null'       => 0,
            'default'        => '1.23',
            'auto_increment' => 0,
        ]);

        $column = DB::integer(name: 'col')->default(default: 1);

        self::assertTrue($parser->parseColumn(column_data: $column_data)->equals(other: $column));
    }

    public function testStringDefaultForIntegerColumn(): void
    {
        $parser = new Parser();

        $column_data = new ColumnData(row: [
            'name'           => 'col',
            'type'           => 'INTEGER',
            'not_null'       => 0,
            'default'        => '\'123\'',
            'auto_increment' => 0,
        ]);

        $column = DB::integer(name: 'col')->default(default: 123);

        self::assertTrue($parser->parseColumn(column_data: $column_data)->equals(other: $column));
    }

    public function testStringDefaultForFloatColumn(): void
    {
        $parser = new Parser();

        $column_data = new ColumnData(row: [
            'name'           => 'col',
            'type'           => 'DOUBLE',
            'not_null'       => 0,
            'default'        => '\'1.23\'',
            'auto_increment' => 0,
        ]);

        $column = DB::float(name: 'col')->default(default: 1.23);

        self::assertTrue($parser->parseColumn(column_data: $column_data)->equals(other: $column));
    }

    public function testParsePrimaryKey(): void
    {
        $parser = new Parser();

        $primary_key = $parser->parsePrimaryKey(columns: []);
        self::assertNull($primary_key);

        $primary_key = $parser->parsePrimaryKey(columns: ['foo', 'bar']);
        self::assertInstanceOf(PrimaryKey::class, $primary_key);
        self::assertTrue(DB::primaryKey(columns: ['foo', 'bar'])->equals(other: $primary_key));
    }

    public function testParseIndex(): void
    {
        $parser = new Parser();

        $rows = [
            new IndexData(row: ['name' => 'ix1', 'column' => 'col1', 'unique' => 0]),
            new IndexData(row: ['name' => '', 'column' => 'col2', 'unique' => 1]),
        ];

        $index = $parser->parseIndex(data: $rows);
        self::assertTrue(DB::index(name: 'ix1', columns: ['col1', 'col2'])->equals(other: $index));

        $rows = [
            new IndexData(row: ['name' => 'ux1', 'column' => 'col1', 'unique' => 1]),
            new IndexData(row: ['name' => '', 'column' => 'col2', 'unique' => 0]),
        ];

        $index = $parser->parseIndex(data: $rows);
        self::assertTrue(DB::unique(name: 'ux1', columns: ['col1', 'col2'])->equals(other: $index));
    }

    public function testParseForeignKey(): void
    {
        $parser = new Parser();

        $rows = [
            new ForeignKeyData(row: [
                'name' => 'fk1',
                'column' => 'col1',
                'foreign_table' => 't',
                'foreign_column' => 'col1',
                'on_update' => 'cascade',
                'on_delete' => 'set null',
            ]),
            new ForeignKeyData(row: [
                'name' => '',
                'column' => 'col2',
                'foreign_table' => '',
                'foreign_column' => 'col2',
                'on_update' => '',
                'on_delete' => '',
            ]),
        ];

        $actual = $parser->parseForeignKey(data: $rows);

        $expected = DB::foreignKey(
            name: 'fk1',
            columns: ['col1', 'col2'],
            foreign_table: 't',
            foreign_columns: ['col1', 'col2'],
        )->onUpdateCascade()->onDeleteSetNull();

        self::assertTrue($expected->equals(other: $actual));
    }

    public function testParseDefault(): void
    {
        $parser = new Parser();

        self::assertNull($parser->parseDefault(default: 'null'));
        self::assertNull($parser->parseDefault(default: 'NULL'));
        self::assertSame(0, $parser->parseDefault(default: '0'));
        self::assertSame(123, $parser->parseDefault(default: '123'));
        self::assertSame(-123, $parser->parseDefault(default: '-123'));
        self::assertSame(0.0, $parser->parseDefault(default: '0.0'));
        self::assertSame(123.0, $parser->parseDefault(default: '123.0'));
        self::assertSame(1.23, $parser->parseDefault(default: '1.23'));
        self::assertSame(1e23, $parser->parseDefault(default: '1e23'));
        self::assertSame(1e-23, $parser->parseDefault(default: '1e-23'));
        self::assertSame(-1e-23, $parser->parseDefault(default: '-1e-23'));
        self::assertSame('foo', $parser->parseDefault(default: '\'foo\''));
        self::assertSame('foo\'bar', $parser->parseDefault(default: '\'foo\'\'bar\''));
        // Missing quotes should not cause an error.
        self::assertSame('foo', $parser->parseDefault(default: 'foo'));
        // Mismatched quotes should not cause an error.
        self::assertSame('f\'o\'o', $parser->parseDefault(default: 'f\'o\'o'));
        self::assertSame('\'fo\'o', $parser->parseDefault(default: '\'fo\'o'));
        self::assertSame('f\'oo\'', $parser->parseDefault(default: 'f\'oo\''));
        // Functions as defaults are not supported but should not cause an error.
        self::assertSame('uuid()', $parser->parseDefault(default: 'uuid()'));
    }
}
