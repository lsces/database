<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Table::class)]
#[CoversClass(ValueObject::class)]
class TableTest extends AbstractTestCase
{
    public function testTablePropertiesMatchConstructorArgumentsWithLists(): void
    {
        $table = DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'id'),
                DB::varchar(name: 'username', length: 255),
                DB::varchar(name: 'email', length: 255),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::unique(name: 'ux1', columns: ['username']),
                DB::index(name: 'ix1', columns: ['email']),
            ],
            foreign_keys: [
                DB::foreignKey(
                    name: 'fk1',
                    columns: ['id'],
                    foreign_table: 'orders',
                    foreign_columns: ['user_id'],
                ),
            ],
        );

        self::assertSame('users', $table->getName());
        self::assertNotNull($table->getPrimaryKey());
        self::assertCount(2, $table->getIndexes());
        self::assertCount(3, $table->getColumns());
        self::assertCount(1, $table->getForeignKeys());
    }

    public function testHasAndGetColumn(): void
    {
        $table = $this->tableWithDefinitions();

        self::assertTrue($table->hasColumn(name: 'id'));
        self::assertFalse($table->hasColumn(name: 'missing'));
        self::assertTrue($table->getColumn(name: 'id')->equals(other: DB::integer(name: 'id')));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Column missing does not exist on users');
        $void = $table->getColumn(name: 'missing');
    }

    public function testAddColumn(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->addColumn(column: DB::integer(name: 'age'));

        self::assertNotSame($table, $new_table);
        self::assertSame('users', $new_table->getName());
        self::assertCount(4, $new_table->getColumns());
        self::assertTrue($new_table->hasColumn(name: 'age'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Column id already exists on users');
        $void = $table->addColumn(column: DB::integer(name: 'id'));
    }

    public function testAlterColumn(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->alterColumn(column: DB::varchar(name: 'username', length: 32));

        self::assertNotSame($table, $new_table);
        self::assertSame('users', $new_table->getName());
        self::assertCount(3, $new_table->getColumns());
        $col = DB::varchar(name: 'username', length: 32);
        self::assertTrue($new_table->getColumn(name: 'username')->equals(other: $col));
        $col = DB::integer(name: 'id');
        self::assertTrue($new_table->getColumn(name: 'id')->equals(other: $col));
        $col = DB::varchar(name: 'email', length: 255);
        self::assertTrue($new_table->getColumn(name: 'email')->equals(other: $col));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Column missing does not exist on users');
        $void = $table->alterColumn(column: DB::integer(name: 'missing'));
    }

    public function testDropColumn(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropColumn(name: 'email');

        self::assertNotSame($table, $new_table);
        self::assertCount(2, $new_table->getColumns());
        self::assertFalse($new_table->hasColumn(name: 'email'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Column missing does not exist on users');
        $void = $table->dropColumn(name: 'missing');
    }

    public function testDropColumnMaintainsList(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropColumn(name: 'id');

        self::assertCount(2, $new_table->getColumns());
        self::assertSame('username', $new_table->getColumns()[0]->getName());
        self::assertSame('email', $new_table->getColumns()[1]->getName());
    }

    public function testSetPrimaryKey(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->setPrimaryKey(DB::primaryKey(columns: ['id', 'username']));

        self::assertNotSame($table, $new_table);
        self::assertNotNull($new_table->getPrimaryKey());
        self::assertSame(['id', 'username'], $new_table->getPrimaryKey()->getColumns());
        self::assertNotNull($table->getPrimaryKey());
        self::assertSame(['id'], $table->getPrimaryKey()->getColumns());
    }

    public function testDropPrimaryKey(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropPrimaryKey();

        self::assertNotSame($table, $new_table);
        self::assertNull($new_table->getPrimaryKey());
        self::assertNotNull($table->getPrimaryKey());
    }

    public function testDropPrimaryKeyWhenNone(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Table empty does not have a primary key');

        $table = DB::table(name: 'empty');
        $void = $table->dropPrimaryKey();
    }

    public function testHasAndGetIndex(): void
    {
        $table = $this->tableWithDefinitions();

        self::assertTrue($table->hasIndex(name: 'ix1'));
        self::assertFalse($table->hasIndex(name: 'missing'));
        self::assertTrue($table->getIndex(name: 'ix1')->equals(other: DB::index(name: 'ix1', columns: ['email'])));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Index missing does not exist on users');
        $void = $table->getIndex(name: 'missing');
    }

    public function testAddIndex(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->addIndex(index: DB::index(name: 'ix2', columns: ['id']));

        self::assertNotSame($table, $new_table);
        self::assertSame('users', $new_table->getName());
        self::assertCount(3, $new_table->getIndexes());
        self::assertTrue($new_table->hasIndex(name: 'ix2'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Index ix1 already exists on users');
        $void = $table->addIndex(index: DB::index(name: 'ix1', columns: ['id']));
    }

    public function testDropIndex(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropIndex(name: 'ix1');

        self::assertNotSame($table, $new_table);
        self::assertCount(1, $new_table->getIndexes());
        self::assertFalse($new_table->hasIndex(name: 'ix1'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Index missing does not exist on users');
        $void = $table->dropIndex(name: 'missing');
    }

    public function testDropIndexMaintainsList(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropIndex(name: 'ux1');

        self::assertCount(1, $new_table->getIndexes());
        self::assertSame('ix1', $new_table->getIndexes()[0]->getName());
    }

    public function testHasAndGetForeignKey(): void
    {
        $table = $this->tableWithDefinitions();

        self::assertTrue($table->hasForeignKey(name: 'fk1'));
        self::assertTrue($table->hasForeignKey(name: 'fk2'));
        self::assertFalse($table->hasForeignKey(name: 'missing'));
        $fk = DB::foreignKey(name: 'fk1', columns: ['id'], foreign_table: 'orders', foreign_columns: ['user_id']);
        self::assertTrue($table->getForeignKey(name: 'fk1')->equals(other: $fk));
        $fk = DB::foreignKey(name: 'fk2', columns: ['email'], foreign_table: 'contacts', foreign_columns: ['email']);
        self::assertTrue($table->getForeignKey(name: 'fk2')->equals(other: $fk));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Foreign key missing does not exist on users');
        $void = $table->getForeignKey(name: 'missing');
    }

    public function testAddForeignKey(): void
    {
        $table = $this->tableWithDefinitions();

        $fk = DB::foreignKey(name: 'fk3', columns: ['email'], foreign_table: 'contacts', foreign_columns: ['email']);

        $new_table = $table->addForeignKey(foreign_key: $fk);

        self::assertNotSame($table, $new_table);
        self::assertSame('users', $new_table->getName());
        self::assertCount(3, $new_table->getForeignKeys());
        self::assertTrue($new_table->hasForeignKey(name: 'fk1'));
        self::assertTrue($new_table->hasForeignKey(name: 'fk2'));
        self::assertTrue($new_table->hasForeignKey(name: 'fk3'));

        $fk = DB::foreignKey(name: 'fk4', columns: ['id'], foreign_table: 'profiles', foreign_columns: ['user_id']);

        $new_table = $this->tableWithDefinitions()->addForeignKey(foreign_key: $fk);

        self::assertCount(3, $new_table->getForeignKeys());
        self::assertTrue($new_table->hasForeignKey(name: 'fk1'));
        self::assertTrue($new_table->hasForeignKey(name: 'fk2'));
        self::assertTrue($new_table->hasForeignKey(name: 'fk4'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Foreign key fk1 already exists on users');
        $fk = DB::foreignKey(name: 'fk1', columns: ['id'], foreign_table: 'orders', foreign_columns: ['user_id']);
        $void = $table->addForeignKey(foreign_key: $fk);
    }

    public function testDropForeignKey(): void
    {
        $table = $this->tableWithDefinitions();

        $new_table = $table->dropForeignKey(name: 'fk1');

        self::assertNotSame($table, $new_table);
        self::assertCount(1, $new_table->getForeignKeys());
        self::assertFalse($new_table->hasForeignKey(name: 'fk1'));
        self::assertTrue($new_table->hasForeignKey(name: 'fk2'));
        self::assertSame('fk2', $new_table->getForeignKeys()[0]->getName());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Foreign key missing does not exist on users');
        $void = $table->dropForeignKey(name: 'missing');
    }

    public function testWithPrefix(): void
    {
        $table = DB::table(
            name: 'foo',
            indexes: [DB::index(name: 'ix1', columns: ['col1'])],
            foreign_keys: [DB::foreignKey(
                name: 'fk1',
                columns: ['col'],
                foreign_table: 'bar',
                foreign_columns: ['col'],
            )],
        )->withPrefix(prefix: 'pfx_');

        self::assertSame('pfx_foo', $table->getName());
        self::assertSame('pfx_ix1', $table->getIndexes()[0]->getName());
        self::assertSame('pfx_fk1', $table->getForeignKeys()[0]->getName());
    }

    public function testWithoutPrefix(): void
    {
        $table = DB::table(
            name: 'pfx_foo',
            indexes: [DB::index(name: 'pfx_ix1', columns: ['col1'])],
            foreign_keys: [DB::foreignKey(
                name: 'pfx_fk1',
                columns: ['col'],
                foreign_table: 'pfx_bar',
                foreign_columns: ['col'],
            )],
        )->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $table->getName());
        self::assertSame('ix1', $table->getIndexes()[0]->getName());
        self::assertSame('fk1', $table->getForeignKeys()[0]->getName());
        self::assertSame('bar', $table->getForeignKeys()[0]->getForeignTable());

        $table = DB::table(
            name: 'foo',
            indexes: [DB::index(name: 'ix1', columns: ['col1'])],
            foreign_keys: [DB::foreignKey(
                name: 'fk1',
                columns: ['col'],
                foreign_table: 'bar',
                foreign_columns: ['col'],
            )],
        )->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $table->getName());
        self::assertSame('ix1', $table->getIndexes()[0]->getName());
        self::assertSame('fk1', $table->getForeignKeys()[0]->getName());
        self::assertSame('bar', $table->getForeignKeys()[0]->getForeignTable());
    }

    public function testEquality(): void
    {
        $table = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        $same = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->equals(other: $same));

        $different_name = DB::table(
            name: 'foo2',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_name));

        $different_column_count = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id')],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_column_count));

        $different_columns = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 32)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_columns));
        self::assertTrue($different_columns->notEquals(other: $table));

        $different_primary_key = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_primary_key));
        self::assertTrue($different_primary_key->notEquals(other: $table));

        $different_index_count = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username']), DB::index(name: 'ix1', columns: ['id'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_index_count));
        self::assertTrue($different_index_count->notEquals(other: $table));

        $different_indexes = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id']),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_indexes));
        self::assertTrue($different_indexes->notEquals(other: $table));

        $different_foreign_key_count = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
        );

        self::assertTrue($table->notEquals(other: $different_foreign_key_count));
        self::assertTrue($different_foreign_key_count->notEquals(other: $table));

        $different_foreign_keys = DB::table(
            name: 'foo',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'bar_id'), DB::varchar(name: 'username', length: 255)],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::unique(name: 'ux1', columns: ['username'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['bar_id'], foreign_table: 'bar', foreign_columns: ['id'])
                    ->onUpdateCascade(),
            ],
        );

        self::assertTrue($table->notEquals(other: $different_foreign_keys));
        self::assertTrue($different_foreign_keys->notEquals(other: $table));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::table(name: 'id');
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }

    private function tableWithDefinitions(): Table
    {
        return DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'id'),
                DB::varchar(name: 'username', length: 255),
                DB::varchar(name: 'email', length: 255),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::unique(name: 'ux1', columns: ['username']),
                DB::index(name: 'ix1', columns: ['email']),
            ],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['id'], foreign_table: 'orders', foreign_columns: ['user_id']),
                DB::foreignKey(name: 'fk2', columns: ['email'], foreign_table: 'contacts', foreign_columns: ['email']),
            ],
        );
    }
}
