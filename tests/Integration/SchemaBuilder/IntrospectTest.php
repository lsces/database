<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DB::class)]
class IntrospectTest extends AbstractIntegrationTestCase
{
    public function testSchemaHasTable(): void
    {
        self::assertTrue(DB::hasTable(table: 'employees'));
        self::assertFalse(DB::hasTable(table: 'nonexistent'));
    }

    public function testSchemaHasColumn(): void
    {
        self::assertTrue(DB::hasColumn(table: 'departments', column: 'name'));
        self::assertFalse(DB::hasColumn(table: 'departments', column: 'nonexistent'));
        self::assertFalse(DB::hasColumn(table: 'nonexistent', column: 'name'));
    }

    public function testIntrospectReturnsColumnsWithCorrectTypes(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'types_test',
                columns: [
                    DB::integer(name: 'int_col')->autoIncrement()->notNull(),
                    DB::float(name: 'float_col'),
                    DB::varchar(name: 'varchar_col', length: 50),
                    DB::text(name: 'text_col'),
                    DB::datetime(name: 'datetime_col'),
                ],
                primary_key: DB::primaryKey(columns: ['int_col']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        self::assertCount(1, $schema->getTables());

        $table = $schema->getTable('types_test');
        self::assertCount(5, $table->getColumns());
        self::assertTrue($table->hasColumn('int_col'));
        self::assertTrue($table->hasColumn('float_col'));
        self::assertTrue($table->hasColumn('varchar_col'));
        self::assertTrue($table->hasColumn('text_col'));
        self::assertTrue($table->hasColumn('datetime_col'));
    }

    public function testIntrospectReturnsPrimaryKey(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'pk_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 50)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('pk_test');
        $pk     = $table->getPrimaryKey();

        self::assertNotNull($pk);
        self::assertSame(['id'], $pk->getColumns());
    }

    public function testIntrospectReturnsCompositePrimaryKey(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'cpk_test',
                columns: [
                    DB::integer(name: 'tenant_id')->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                    DB::varchar(name: 'role', length: 50)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['tenant_id', 'user_id']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('cpk_test');
        $pk     = $table->getPrimaryKey();

        self::assertNotNull($pk);
        self::assertSame(['tenant_id', 'user_id'], $pk->getColumns());
    }

    public function testIntrospectReturnsIndexes(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'idx_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'email', length: 255)->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'idx_email', columns: ['email']),
                    DB::index(name: 'idx_name', columns: ['name']),
                ],
            ),
        ]);

        $this->applySchema($target);

        $schema  = DB::introspect();
        $table   = $schema->getTable('idx_test');
        $indexes = $table->getIndexes();

        self::assertCount(2, $indexes);
        self::assertTrue($table->hasIndex('idx_email'));
        self::assertTrue($table->hasIndex('idx_name'));
    }

    public function testIntrospectReturnsForeignKeys(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'parent_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_parent', columns: ['parent_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('child');
        $fks    = $table->getForeignKeys();

        self::assertCount(1, $fks);
        self::assertTrue($table->hasForeignKey('fk_parent'));
    }

    public function testIntrospectRespectsTablePrefix(): void
    {
        $quote = DB::connection()->adaptor()->quote(...);

        DB::connection()->exec('CREATE TABLE ' . $quote('pfx_one') . ' (id INTEGER)');
        DB::connection()->exec('CREATE TABLE ' . $quote('pfx_two') . ' (id INTEGER)');
        DB::connection()->exec('CREATE TABLE ' . $quote('other_table') . ' (id INTEGER)');

        $pdo = DB::connection()->pdo();
        DB::disconnect();
        DB::attach($pdo, 'pfx_');
        $schema = DB::introspect();
        $names  = array_map(
            static fn ($t) => $t->getName(),
            $schema->getTables(),
        );

        self::assertContains('one', $names);
        self::assertContains('two', $names);
        self::assertNotContains('other_table', $names);
    }

    public function testIntrospectReturnsNullability(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'null_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'required_col')->notNull(),
                    DB::integer(name: 'nullable_col'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('null_test');

        $required = $table->getColumn('required_col');
        $nullable = $table->getColumn('nullable_col');

        self::assertTrue($required->isNotNull());
        self::assertFalse($nullable->isNotNull());
    }

    public function testIntrospectReturnsDefaults(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'default_test',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'int_default')->default(default: 42),
                    DB::varchar(name: 'str_default', length: 50)->default(default: 'hello'),
                    DB::varchar(name: 'empty_default', length: 50)->default(default: ''),
                    DB::integer(name: 'no_default'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('default_test');

        $intCol   = $table->getColumn('int_default');
        $strCol   = $table->getColumn('str_default');
        $emptyCol = $table->getColumn('empty_default');
        $noCol    = $table->getColumn('no_default');

        self::assertSame(42, $intCol->getDefault());
        self::assertSame('hello', $strCol->getDefault());
        self::assertSame('', $emptyCol->getDefault());
        self::assertNull($noCol->getDefault());
    }
}
