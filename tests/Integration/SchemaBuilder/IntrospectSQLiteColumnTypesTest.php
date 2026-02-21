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
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\VarcharType;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class IntrospectSQLiteColumnTypesTest extends AbstractIntegrationTestCase
{
    public function setUp(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $this->markTestSkipped();
        }

        parent::setUp();
    }

    public function tearDown(): void
    {
        if ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            parent::tearDown();
        }
    }

    public function testAutoIncrementCreatesPositiveIdsAfterNegativeSeed(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'identity_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::text(name: 'name'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        DB::query(table: 'identity_test')->insert(['id' => -1, 'name' => 'default']);

        self::assertSame(1, DB::query(table: 'identity_test')->insertGetId(['name' => 'first'], 'id'));
        $column = DB::introspect()->getTable('identity_test')->getColumn('id');
        self::assertInstanceOf(IntegerType::class, $column);
        self::assertTrue($column->isAutoIncrement());

        $changes = DB::migrate(
            target: $target,
            mode: new MigrationMode(strict_not_null: false),
            execute: false,
        );
        self::assertSame([], iterator_to_array($changes));
    }

    public function testLegacyPrimaryKeyIsUpgradedToAutoIncrement(): void
    {
        DB::connection()->exec(
            'CREATE TABLE "pfx_legacy" ("id" INTEGER NOT NULL PRIMARY KEY, "name" TEXT, "AUTOINCREMENT" TEXT)',
        );
        DB::query(table: 'legacy')->insert(['id' => -1, 'name' => 'default']);
        DB::query(table: 'legacy')->insert(['id' => 0, 'name' => 'existing']);

        $column = DB::introspect()->getTable('legacy')->getColumn('id');
        self::assertInstanceOf(IntegerType::class, $column);
        self::assertFalse($column->isAutoIncrement());

        $target = DB::schema(tables: [
            DB::table(
                name: 'legacy',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::text(name: 'name'),
                    DB::text(name: 'AUTOINCREMENT'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        self::assertSame('default', DB::query()->from('legacy')->whereEqual('id', -1)->value('name'));
        self::assertSame('existing', DB::query()->from('legacy')->whereEqual('id', 0)->value('name'));
        self::assertSame(1, DB::query(table: 'legacy')->insertGetId(['name' => 'first'], 'id'));
        $column = DB::introspect()->getTable('legacy')->getColumn('id');
        self::assertInstanceOf(IntegerType::class, $column);
        self::assertTrue($column->isAutoIncrement());
    }

    public function testRecreatingAutoIncrementTablePreservesSequence(): void
    {
        DB::connection()->exec(
            'CREATE TABLE "pfx_sequence_test" ("id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT, "name" VARCHAR(10))',
        );
        DB::query(table: 'sequence_test')->insert(['id' => 100, 'name' => 'removed']);
        DB::query(table: 'sequence_test')->whereEqual('id', 100)->delete();
        DB::query(table: 'sequence_test')->insert(['id' => 1, 'name' => 'retained']);

        $target = DB::schema(tables: [
            DB::table(
                name: 'sequence_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 20),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        self::assertSame('retained', DB::query()->from('sequence_test')->whereEqual('id', 1)->value('name'));
        self::assertSame(101, DB::query(table: 'sequence_test')->insertGetId(['name' => 'next'], 'id'));

        DB::query(table: 'sequence_test')->whereGreaterThanOrEqual('id', 0)->delete();
        $wider = $target->withTable(
            'sequence_test',
            static fn (Table $table): Table => $table->alterColumn(DB::varchar(name: 'name', length: 30)),
        );
        $this->applySchema($wider);

        self::assertSame(102, DB::query(table: 'sequence_test')->insertGetId(['name' => 'later'], 'id'));
    }

    public function testSQLiteColumnTypesAreConvertedToSupportedTypes(): void
    {
        DB::connection()->exec('CREATE TABLE "pfx_types" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            -- Integer types
            "col_tinyint"     TINYINT,
            "col_smallint"    SMALLINT,
            "col_mediumint"   MEDIUMINT,
            "col_bigint"      BIGINT,
            "col_int2"        INT2,
            "col_int8"        INT8,
            "col_lower_int"   integer,

            -- Floating point types
            "col_real"        REAL,
            "col_float"       FLOAT,
            "col_double"      DOUBLE,
            "col_double_prec" DOUBLE PRECISION,
            "col_lower_float" double,

            -- String types (mapped to TEXT)
            "col_char"        CHARACTER(50),
            "col_nchar"       NCHAR(50),
            "col_nvarchar"    NVARCHAR(100),
            "col_clob"        CLOB,
            "col_text"        TEXT,
            "col_mediumtext"  MEDIUMTEXT,
            "col_lower_varchar" varchar,

            -- Blob types (UNSUPPORTED)
            "col_blob"        BLOB,

            -- Date/time types
            "col_datetime"    DATETIME,

            -- Unsupported types
            "col_numeric"     NUMERIC,
            "col_decimal"     DECIMAL(10,2),
            "col_date"        DATE,
            "col_boolean"     BOOLEAN
        )');

        // Before migration, unsupported types should be introspected as UnsupportedType
        $before  = DB::introspect();
        $columns = $before->getTable('types')->getColumns();

        $before_map = [];
        foreach ($columns as $column) {
            $before_map[$column->getName()] = $column;
        }

        // BLOB and other unrecognised types are UNSUPPORTED
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_blob']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_numeric']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_decimal']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_date']);
        self::assertInstanceOf(UnsupportedType::class, $before_map['col_boolean']);

        // These types already match supported CASE branches in SQLite's COLUMNS_SQL
        // (INT types match '%INT%', TEXT/CHAR/CLOB match text patterns, etc.)
        // but we still want to verify the full migration round-trip works
        self::assertInstanceOf(IntegerType::class, $before_map['col_tinyint']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_smallint']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_mediumint']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_bigint']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_int2']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_int8']);
        self::assertInstanceOf(IntegerType::class, $before_map['col_lower_int']);
        self::assertInstanceOf(FloatType::class, $before_map['col_real']);
        self::assertInstanceOf(FloatType::class, $before_map['col_float']);
        self::assertInstanceOf(FloatType::class, $before_map['col_double']);
        self::assertInstanceOf(FloatType::class, $before_map['col_double_prec']);
        self::assertInstanceOf(FloatType::class, $before_map['col_lower_float']);
        self::assertInstanceOf(TextType::class, $before_map['col_char']);
        self::assertInstanceOf(TextType::class, $before_map['col_nchar']);
        self::assertInstanceOf(TextType::class, $before_map['col_nvarchar']);
        self::assertInstanceOf(TextType::class, $before_map['col_clob']);
        self::assertInstanceOf(TextType::class, $before_map['col_text']);
        self::assertInstanceOf(TextType::class, $before_map['col_mediumtext']);
        self::assertInstanceOf(TextType::class, $before_map['col_lower_varchar']);
        self::assertInstanceOf(DatetimeType::class, $before_map['col_datetime']);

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
                    DB::integer(name: 'col_int2'),
                    DB::integer(name: 'col_int8'),
                    DB::integer(name: 'col_lower_int'),
                    DB::float(name: 'col_real'),
                    DB::float(name: 'col_float'),
                    DB::float(name: 'col_double'),
                    DB::float(name: 'col_double_prec'),
                    DB::float(name: 'col_lower_float'),
                    DB::text(name: 'col_char'),
                    DB::text(name: 'col_nchar'),
                    DB::text(name: 'col_nvarchar'),
                    DB::text(name: 'col_clob'),
                    DB::text(name: 'col_text'),
                    DB::text(name: 'col_mediumtext'),
                    DB::text(name: 'col_lower_varchar'),
                    DB::text(name: 'col_blob'),
                    DB::datetime(name: 'col_datetime'),
                    DB::integer(name: 'col_numeric'),
                    DB::integer(name: 'col_decimal'),
                    DB::datetime(name: 'col_date'),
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

        // Integer types
        self::assertInstanceOf(IntegerType::class, $after_map['col_tinyint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_smallint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_mediumint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_bigint']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_int2']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_int8']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_lower_int']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_numeric']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_decimal']);
        self::assertInstanceOf(IntegerType::class, $after_map['col_boolean']);

        // Floating point types
        self::assertInstanceOf(FloatType::class, $after_map['col_real']);
        self::assertInstanceOf(FloatType::class, $after_map['col_float']);
        self::assertInstanceOf(FloatType::class, $after_map['col_double']);
        self::assertInstanceOf(FloatType::class, $after_map['col_double_prec']);
        self::assertInstanceOf(FloatType::class, $after_map['col_lower_float']);

        // Text types
        self::assertInstanceOf(TextType::class, $after_map['col_char']);
        self::assertInstanceOf(TextType::class, $after_map['col_nchar']);
        self::assertInstanceOf(TextType::class, $after_map['col_nvarchar']);
        self::assertInstanceOf(TextType::class, $after_map['col_clob']);
        self::assertInstanceOf(TextType::class, $after_map['col_text']);
        self::assertInstanceOf(TextType::class, $after_map['col_mediumtext']);
        self::assertInstanceOf(TextType::class, $after_map['col_lower_varchar']);
        self::assertInstanceOf(TextType::class, $after_map['col_blob']);

        // Date/time types
        self::assertInstanceOf(DatetimeType::class, $after_map['col_datetime']);
        self::assertInstanceOf(DatetimeType::class, $after_map['col_date']);

        // Running the migration a second time should produce no SQL statements
        $sql = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        self::assertSame([], iterator_to_array($sql));
    }
}
