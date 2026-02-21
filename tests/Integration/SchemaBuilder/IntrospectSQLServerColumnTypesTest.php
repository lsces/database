<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\DatetimeType;
use Fisharebest\Database\Schema\FloatType;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\VarcharType;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class IntrospectSQLServerColumnTypesTest extends AbstractIntegrationTestCase
{
    public function setUp(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlsrv') {
            $this->markTestSkipped();
        }

        parent::setUp();
    }

    public function tearDown(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlsrv') {
            parent::tearDown();
        }
    }

    /*
     * Conversion from DATETIME2 to DATETIME is not tested - default scale 7 already matches the CASE branch
     */
    public function testSQLServerColumnTypesAreConvertedToSupportedTypes(): void
    {
        DB::connection()->exec('CREATE TABLE [pfx_types] (
            [id] INT IDENTITY(1,1) PRIMARY KEY,
            -- Integer types
            [col_tinyint]     TINYINT,
            [col_smallint]    SMALLINT,
            [col_bigint]      BIGINT,

            -- Floating point types
            [col_real]        REAL,
            [col_decimal]     DECIMAL(10,2),
            [col_numeric]     NUMERIC(10,2),
            [col_money]       MONEY,

            -- String types
            [col_char]        CHAR(50),
            [col_varchar]     VARCHAR(100),
            [col_nchar]       NCHAR(50),
            [col_nvarchar]    NVARCHAR(100),
            [col_text]        TEXT,
            [col_ntext]       NTEXT,
            [col_varchar_max] VARCHAR(MAX),

            -- Binary types
            [col_binary]      BINARY(16),
            [col_varbinary]   VARBINARY(255),

            -- Date/time types
            [col_date]        DATE,
            [col_time]        TIME,
            [col_datetime]    DATETIME,
            [col_datetime2]   DATETIME2,
            [col_datetimeoffset] DATETIMEOFFSET,

            -- Other types
            [col_bit]         BIT,
            [col_uniqueid]    UNIQUEIDENTIFIER,
            [col_xml]         XML
        )');

        // Before migration, unsupported types should be introspected as UnsupportedType
        $before  = DB::introspect();
        $columns = $before->getTable('types')->getColumns();

        $before_map = [];
        foreach ($columns as $column) {
            $before_map[$column->getName()] = $column;
        }

        // These types do not match any supported CASE branch in COLUMNS_SQL
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_tinyint']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_smallint']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_bigint']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_real']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_decimal']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_numeric']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_money']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_char']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_varchar']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_nchar']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_nvarchar']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_text']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_ntext']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_varchar_max']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_binary']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_varbinary']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_date']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_time']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_datetime']);
        // col_datetime2 matches the CASE branch (system_type_id 42, scale 7)
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_datetimeoffset']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_bit']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_uniqueid']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_xml']);

        // Apply migration to convert all columns to supported types
        $target = DB::schema(tables: [
            DB::table(
                name: 'types',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'col_tinyint'),
                    DB::integer(name: 'col_smallint'),
                    DB::integer(name: 'col_bigint'),
                    DB::float(name: 'col_real'),
                    DB::float(name: 'col_decimal'),
                    DB::float(name: 'col_numeric'),
                    DB::float(name: 'col_money'),
                    DB::varchar(name: 'col_char', length: 50),
                    DB::varchar(name: 'col_varchar', length: 100),
                    DB::varchar(name: 'col_nchar', length: 50),
                    DB::varchar(name: 'col_nvarchar', length: 100),
                    DB::text(name: 'col_text'),
                    DB::text(name: 'col_ntext'),
                    DB::text(name: 'col_varchar_max'),
                    DB::text(name: 'col_binary'),
                    DB::text(name: 'col_varbinary'),
                    DB::datetime(name: 'col_date'),
                    DB::datetime(name: 'col_time'),
                    DB::datetime(name: 'col_datetime'),
                    DB::datetime(name: 'col_datetime2'),
                    DB::datetime(name: 'col_datetimeoffset'),
                    DB::integer(name: 'col_bit'),
                    DB::varchar(name: 'col_uniqueid', length: 36),
                    DB::text(name: 'col_xml'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        // After migration, all columns should now be recognised as supported types
        $after   = DB::introspect();
        $columns = $after->getTable('types')->getColumns();

        $after_map = [];
        foreach ($columns as $column) {
            $after_map[$column->getName()] = $column;
        }

        // Integer types should be converted to IntegerType
        self::assertInstanceOf(IntegerType::class, $after_map['col_tinyint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_smallint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_bigint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_bit']);

        // Floating point types should be converted to FloatType
        self::assertInstanceOf(FloatType::class, $after_map['col_real']);
        self::assertInstanceOf(FloatType::class, $after_map['col_decimal']);
        self::assertInstanceOf(FloatType::class, $after_map['col_numeric']);
        self::assertInstanceOf(FloatType::class, $after_map['col_money']);

        // String types should be converted to VarcharType
        self::assertInstanceOf(VarcharType::class, $after_map['col_char']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_varchar']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_nchar']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_nvarchar']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_uniqueid']);

        // Text types should be converted to TextType
        self::assertInstanceOf(TextType::class, $after_map['col_text']);
        self::assertInstanceOf(TextType::class, $after_map['col_ntext']);
        self::assertInstanceOf(TextType::class, $after_map['col_varchar_max']);
        self::assertInstanceOf(TextType::class, $after_map['col_binary']);
        self::assertInstanceOf(TextType::class, $after_map['col_varbinary']);
        self::assertInstanceOf(TextType::class, $after_map['col_xml']);

        // Date/time types should be converted to DatetimeType
        self::assertInstanceOf(DatetimeType::class, $after_map['col_date']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_time']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_datetime']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_datetime2']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_datetimeoffset']);

        // Running the migration a second time should produce no SQL statements
        $sql = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        self::assertSame([], iterator_to_array($sql));
    }
}
