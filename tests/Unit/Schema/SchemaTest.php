<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\ForeignKeyCycle;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use AssertionError;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Fisharebest\TestDatabase\AbstractTestCase;

use function array_map;

#[CoversClass(Schema::class)]
#[CoversClass(ValueObject::class)]
class SchemaTest extends AbstractTestCase
{
    public function testHasTable(): void
    {
        $schema = DB::schema(
            tables: [
                DB::table(name: 'foo'),
            ],
        );

        self::assertTrue($schema->hasTable('foo'));
        self::assertFalse($schema->hasTable('bar'));
    }

    public function testGetTable(): void
    {
        $schema = DB::schema(
            tables: [
                DB::table(name: 'foo'),
            ],
        );

        self::assertSame('foo', $schema->getTable('foo')->getName());
    }

    public function testGetNonExistingTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table "bar" does not exist');

        $schema = DB::schema(
            tables: [
                DB::table(name: 'foo'),
            ],
        );

        $void = $schema->getTable(name: 'bar');
    }

    public function testAddTable(): void
    {
        $original = DB::schema(
            tables: [
                DB::table(name: 'foo'),
                DB::table(name: 'baz'),
            ],
        );

        $schema = $original->addTable(DB::table(name: 'bar'));

        self::assertSame(['foo', 'baz', 'bar'], array_map(
            static fn (Table $table): string => $table->getName(),
            $schema->getTables(),
        ));
        self::assertTrue($schema->hasTable('foo'));
        self::assertTrue($schema->hasTable('baz'));
        self::assertTrue($schema->hasTable('bar'));
        self::assertCount(3, $schema->getTables());
        self::assertCount(2, $original->getTables());
        self::assertFalse($original->hasTable('bar'));
    }

    public function testAddExistingTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table "foo" already exists');

        $schema = DB::schema(tables: [DB::table(name: 'foo')]);

        $void = $schema->addTable(DB::table(name: 'foo'));
    }

    public function testAlterTable(): void
    {
        $original = DB::schema(
            tables: [
                DB::table(name: 'foo', columns: [DB::integer(name: 'id')]),
                DB::table(name: 'bar'),
            ],
        );

        $altered = DB::table(
            name: 'foo',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'other_id'),
            ],
        );

        $schema = $original->alterTable($altered);

        self::assertCount(2, $schema->getTable('foo')->getColumns());
        self::assertCount(1, $original->getTable('foo')->getColumns());
        self::assertTrue($schema->hasTable('bar'));
        self::assertCount(2, $schema->getTables());
    }

    public function testAlterNonExistingTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table "bar" does not exist');

        $schema = DB::schema(tables: [DB::table(name: 'foo')]);

        $void = $schema->alterTable(DB::table(name: 'bar'));
    }

    public function testDropTable(): void
    {
        $original = DB::schema(
            tables: [
                DB::table(name: 'foo'),
                DB::table(name: 'bar'),
            ],
        );

        $schema = $original->dropTable(name: 'bar');

        self::assertCount(1, $schema->getTables());
        self::assertTrue($schema->hasTable('foo'));
        self::assertFalse($schema->hasTable('bar'));
        self::assertCount(2, $original->getTables());
        self::assertTrue($original->hasTable('bar'));
    }

    public function testDropTableMaintainsList(): void
    {
        $original = DB::schema(
            tables: [
                DB::table(name: 'foo'),
                DB::table(name: 'bar'),
                DB::table(name: 'baz'),
            ],
        );

        $schema = $original->dropTable(name: 'foo');

        self::assertCount(2, $schema->getTables());
        self::assertSame('bar', $schema->getTables()[0]->getName());
        self::assertSame('baz', $schema->getTables()[1]->getName());
    }

    public function testDropNonExistingTable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table "bar" does not exist');

        $schema = DB::schema(tables: [DB::table(name: 'foo')]);

        $void = $schema->dropTable(name: 'bar');
    }

    public function testWithTable(): void
    {
        $original = DB::schema(
            tables: [
                DB::table(name: 'foo', columns: [DB::integer(name: 'id')]),
                DB::table(name: 'bar'),
            ],
        );

        $schema = $original->withTable('foo', fn (Table $t) => $t->addColumn(DB::varchar('name', 255)));

        self::assertCount(2, $schema->getTable('foo')->getColumns());
        self::assertTrue($schema->getTable('foo')->hasColumn('name'));
        self::assertCount(1, $original->getTable('foo')->getColumns());
    }

    public function testWithTableNonExisting(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table "missing" does not exist');

        $schema = DB::schema(tables: [DB::table(name: 'foo')]);

        $void = $schema->withTable('missing', fn (Table $t) => $t);
    }

    /**
     * @return array<int, array<int, Table>>
     */
    public static function sortByForeignKeyDependenciesDataProvider(): array
    {
        $user = DB::table(
            name: 'user',
            columns: [
                DB::integer(name: 'id'),
            ],
        );

        $post = DB::table(
            name: 'post',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'user_id'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'ix1', columns: ['user_id'])],
            foreign_keys: [
                DB::foreignKey(
                    name: 'fk1',
                    columns: ['user_id'],
                    foreign_table: 'user',
                    foreign_columns: ['id'],
                ),
            ],
        );

        $comment = DB::table(
            name: 'comment',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'post_id'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'comment_ix1', columns: ['post_id'])],
            foreign_keys: [
                DB::foreignKey(
                    name: 'fk1',
                    columns: ['post_id'],
                    foreign_table: 'post',
                    foreign_columns: ['id'],
                ),
            ],
        );

        return [
            [$comment, $post, $user],
            [$comment, $user, $post],
            [$post, $comment, $user],
            [$post, $user, $comment],
            [$user, $comment, $post],
            [$user, $post, $comment],
        ];
    }

    #[DataProvider('sortByForeignKeyDependenciesDataProvider')]
    public function testSortByForeignKeyDependencies(Table $table1, Table $table2, Table $table3): void
    {
        $tables = (new schema(tables: [$table1, $table2, $table3]))->sortByForeignKeyDependencies()->getTables();
        $names  = array_map(static fn (Table $table): string => $table->getName(), $tables);
        self::assertSame(['user', 'post', 'comment'], $names, implode(',', $names));
    }

    public function testSortByForeignKeyDependenciesWithCycle(): void
    {
        $table1 = DB::table(
            name: 'table1',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'table2_id'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'table1_ix', columns: ['user_id'])],
            foreign_keys: [
                DB::foreignKey(
                    name: 'table1_fk',
                    columns: ['table2_id'],
                    foreign_table: 'table2',
                    foreign_columns: ['id'],
                ),
            ],
        );

        $table2 = DB::table(
            name: 'table2',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'table1_id'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'table2_ix', columns: ['table1_id'])],
            foreign_keys: [
                DB::foreignKey(
                    name: 'table2_fk',
                    columns: ['table1_id'],
                    foreign_table: 'table1',
                    foreign_columns: ['id'],
                ),
            ],
        );

        try {
            $void = (new schema(tables: [$table1, $table2]))->sortByForeignKeyDependencies();
        } catch (ForeignKeyCycle $ex) {
            self::assertSame('Foreign key cycle detected in tables: table1, table2', $ex->getMessage());
            self::assertCount(2, $ex->getTables());
        }
    }

    public function testWithPrefix(): void
    {
        $schema = DB::schema(tables: [DB::table(name: 'foo')])->withPrefix(prefix: 'pfx_');

        self::assertSame('pfx_foo', $schema->getTables()[0]->getName());
    }

    public function testWithoutPrefix(): void
    {
        $schema = DB::schema(tables: [DB::table(name: 'pfx_foo')])->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $schema->getTables()[0]->getName());

        $schema = DB::schema(tables: [DB::table(name: 'foo')])->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $schema->getTables()[0]->getName());
    }

    public function testSortByForeignKeyDependenciesWithSelfReference(): void
    {
        $table = DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'manager_id'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'ix_manager', columns: ['manager_id'])],
            foreign_keys: [
                DB::foreignKey(
                    name: 'fk_manager',
                    columns: ['manager_id'],
                    foreign_table: 'users',
                    foreign_columns: ['id'],
                ),
            ],
        );

        $schema = DB::schema(tables: [$table])->sortByForeignKeyDependencies();

        self::assertSame(['users'], array_map(
            static fn (Table $tbl): string => $tbl->getName(),
            $schema->getTables(),
        ));
    }

    public function testEquality(): void
    {
        $foo1 = DB::table(name: 'foo');
        $foo2 = DB::table(name: 'foo');
        $bar1 = DB::table(name: 'bar');
        $bar2 = DB::table(name: 'bar');
        $baz1 = DB::table(name: 'baz');
        $baz2 = DB::table(name: 'baz');

        // Same tables, different order.
        self::assertTrue(
            DB::schema(tables: [$foo1, $bar1, $baz1])->equals(other: DB::schema(tables: [$baz2, $bar2, $foo2]))
        );

        // Different number of tables.
        self::assertTrue(DB::schema(tables: [$foo1, $bar1])->notEquals(other: DB::schema(tables: [$foo2])));
        self::assertTrue(DB::schema(tables: [$foo1])->notEquals(other: DB::schema(tables: [$foo2, $bar2])));

        // Different tables.
        self::assertTrue(DB::schema(tables: [$foo1, $baz1])->notEquals(other: DB::schema(tables: [$bar2, $foo2])));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::schema();
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
