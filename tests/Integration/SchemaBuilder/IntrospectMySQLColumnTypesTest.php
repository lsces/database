<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Driver;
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
class IntrospectMySQLColumnTypesTest extends AbstractIntegrationTestCase
{
    public function setUp(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) !== Driver::MySQL->value) {
            $this->markTestSkipped();
        }

        parent::setUp();
    }

    public function tearDown(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === Driver::MySQL->value) {
            parent::tearDown();
        }
    }

    public function testMySQLColumnTypesAreConvertedToSupportedTypes(): void
    {
        DB::connection()->exec('CREATE TABLE `pfx_types` (
            id                INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            -- Integer types
            col_tinyint       TINYINT,
            col_smallint      SMALLINT,
            col_mediumint     MEDIUMINT,
            col_bigint        BIGINT,
            col_int_unsigned  INT UNSIGNED,
            col_tinyint_unsigned TINYINT UNSIGNED,

            -- Floating point types
            col_float         FLOAT,
            col_decimal       DECIMAL(10,2),

            -- String types
            col_char          CHAR(50),
            col_varchar       VARCHAR(100) COLLATE utf8mb3_general_ci,
            col_tinytext      TINYTEXT,
            col_text          TEXT,
            col_mediumtext    MEDIUMTEXT,
            col_enum          ENUM("a", "b", "c"),
            col_set           SET("x", "y", "z"),

            -- Binary types
            col_binary        BINARY(16),
            col_varbinary     VARBINARY(255),
            col_tinyblob      TINYBLOB,
            col_blob          BLOB,
            col_mediumblob    MEDIUMBLOB,
            col_longblob      LONGBLOB,

            -- Date/time types
            col_date          DATE,
            col_time          TIME,
            col_datetime      DATETIME,
            col_timestamp     TIMESTAMP NULL,
            col_year          YEAR,

            -- Other types
            col_bit           BIT(8),
            col_json          JSON,
            col_boolean       BOOLEAN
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
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_mediumint']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_bigint']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_int_unsigned']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_tinyint_unsigned']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_float']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_decimal']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_char']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_varchar']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_tinytext']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_text']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_mediumtext']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_enum']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_set']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_binary']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_varbinary']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_tinyblob']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_blob']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_mediumblob']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_longblob']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_date']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_time']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_datetime']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_timestamp']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_year']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_bit']);
        // MariaDB implements JSON as LONGTEXT, so it may already be TextType
        self::assertContains($before_map['col_json']::class, [UnsupportedType::class, TextType::class]);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_boolean']);

        // Apply migration to convert all columns to supported types
        $target = DB::schema(tables: [
            DB::table(
                name: 'types',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'col_tinyint'),
                    DB::integer(name: 'col_smallint'),
                    DB::integer(name: 'col_mediumint'),
                    DB::integer(name: 'col_bigint'),
                    DB::integer(name: 'col_int_unsigned'),
                    DB::integer(name: 'col_tinyint_unsigned'),
                    DB::float(name: 'col_float'),
                    DB::float(name: 'col_decimal'),
                    DB::varchar(name: 'col_char', length: 50),
                    DB::varchar(name: 'col_varchar', length: 100),
                    DB::varchar(name: 'col_enum', length: 1),
                    DB::varchar(name: 'col_set', length: 5),
                    DB::text(name: 'col_tinytext'),
                    DB::text(name: 'col_text'),
                    DB::text(name: 'col_mediumtext'),
                    DB::text(name: 'col_binary'),
                    DB::text(name: 'col_varbinary'),
                    DB::text(name: 'col_tinyblob'),
                    DB::text(name: 'col_blob'),
                    DB::text(name: 'col_mediumblob'),
                    DB::text(name: 'col_longblob'),
                    DB::datetime(name: 'col_date'),
                    DB::datetime(name: 'col_time'),
                    DB::datetime(name: 'col_datetime'),
                    DB::datetime(name: 'col_timestamp'),
                    DB::datetime(name: 'col_year'),
                    DB::integer(name: 'col_bit'),
                    DB::text(name: 'col_json'),
                    DB::integer(name: 'col_boolean'),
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
        self::assertInstanceOf(IntegerType::class, $after_map['col_mediumint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_bigint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_int_unsigned']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_tinyint_unsigned']);

        // Floating point types should be converted to FloatType
        self::assertInstanceOf(FloatType::class, $after_map['col_float']);
        self::assertInstanceOf(FloatType::class, $after_map['col_decimal']);

        // String types should be converted to VarcharType
        self::assertInstanceOf(VarcharType::class, $after_map['col_char']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_varchar']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_enum']);
        self::assertInstanceOf(VarcharType::class, $after_map['col_set']);

        // Text types should be converted to TextType
        self::assertInstanceOf(TextType::class, $after_map['col_tinytext']);
        self::assertInstanceOf(TextType::class, $after_map['col_text']);
        self::assertInstanceOf(TextType::class, $after_map['col_mediumtext']);

        // Binary/blob types should be converted to TextType
        self::assertInstanceOf(TextType::class, $after_map['col_binary']);
        self::assertInstanceOf(TextType::class, $after_map['col_varbinary']);
        self::assertInstanceOf(TextType::class, $after_map['col_tinyblob']);
        self::assertInstanceOf(TextType::class, $after_map['col_blob']);
        self::assertInstanceOf(TextType::class, $after_map['col_mediumblob']);
        self::assertInstanceOf(TextType::class, $after_map['col_longblob']);

        // Date/time types should be converted to DatetimeType
        self::assertInstanceOf(DatetimeType::class, $after_map['col_date']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_time']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_datetime']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_timestamp']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_year']);

        // Other types
        self::assertInstanceOf(IntegerType::class, $after_map['col_bit']);
        self::assertInstanceOf(TextType::class, $after_map['col_json']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_boolean']);

        // Running the migration a second time should produce no SQL statements
        $sql = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        self::assertSame([], iterator_to_array($sql));
    }
}
