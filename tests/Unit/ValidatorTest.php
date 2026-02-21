<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\InvalidSchema;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

use function str_repeat;

#[CoversClass(Validator::class)]
class ValidatorTest extends AbstractTestCase
{
    public function testValidName(): void
    {
        $this->expectNotToPerformAssertions();

        $validator = new Validator();

        $validator->validateName(name: str_repeat('x', 31), message: '');
        $validator->validateName(name: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', message: '');
        $validator->validateName(name: 'abcdefghijklmnopqrstuvwxyz', message: '');
        $validator->validateName(name: '0123456789', message: '');
        $validator->validateName(name: '-_+$# ', message: '');
    }

    public function testNamesMayNotExceed31Characters(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Name "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" is longer than 31 characters.');

        $validator = new Validator();
        $validator->validateName(name: str_repeat('x', 32), message: 'Name ');
    }

    public function testNamesMayNotContainInvalidCharacters(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Name "foo"bar" contains invalid characters (").');

        $validator = new Validator();
        $validator->validateName(name: 'foo"bar', message: 'Name ');
    }

    public function testInvalidCharactersAreOnlyShownOnceInErrorMessage(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Name "foo"bar"baz" contains invalid characters (").');

        $validator = new Validator();
        $validator->validateName(name: 'foo"bar"baz', message: 'Name ');
    }

    public function testNamesMayNotContainUTF8Characters(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            "Name \"e\u{00E8}\u{00E9}\" contains invalid characters (\u{00E8}\u{00E9})."
        );

        $validator = new Validator();
        $validator->validateName(name: "e\u{00E8}\u{00E9}", message: 'Name ');
    }

    public function testColumn(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Column "table"."f[o]o": "f[o]o" contains invalid characters ([]).');

        $table  = DB::table(name: 'table');
        $column = DB::integer(name: 'f[o]o');

        $validator = new Validator();
        $validator->validateColumn(column: $column, table: $table);
    }

    public function testColumnVarcharLengthOK(): void
    {
        $this->expectNotToPerformAssertions();

        $table      = DB::table(name: 'table');
        $column1    = DB::varchar(name: 'foo', length: 1);
        $column2000 = DB::varchar(name: 'foo', length: 2000);

        $validator = new Validator();
        $validator->validateColumn(column: $column1, table: $table);
        $validator->validateColumn(column: $column2000, table: $table);
    }

    public function testColumnVarcharMaxLength(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Column "table"."foo": Varchar length 2001 is not between 1 and 2000.');

        $table  = DB::table(name: 'table');
        $column = DB::varchar(name: 'foo', length: 2001);

        $validator = new Validator();
        $validator->validateColumn(column: $column, table: $table);
    }

    public function testColumnVarcharMinLength(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Column "table"."foo": Varchar length 0 is not between 1 and 2000.');

        $table  = DB::table(name: 'table');
        $column = DB::varchar(name: 'foo', length: 0);

        $validator = new Validator();
        $validator->validateColumn(column: $column, table: $table);
    }

    public function testTable(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Table "ta[b]le" contains invalid characters ([]).');

        $validator = new Validator();
        $validator->validateSchema(schema: new Schema([DB::table(name: 'ta[b]le')]));
    }

    public function testTableWithoutPrimaryKeyIsValid(): void
    {
        $this->expectNotToPerformAssertions();

        $table = DB::table(name: 'foo', columns: [DB::integer(name: 'foo')]);

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema());
    }

    public function testTableColumnsAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Column "foo"."b[a]r": "b[a]r" contains invalid characters ([]).');

        $table = DB::table(
            name: 'foo',
            columns: [
                DB::integer('b[a]r'),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema());
    }

    public function testTablePrimaryKeyIsValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Primary key on "foo": "b[a]r" contains invalid characters ([]).');

        $table = DB::table(
            name: 'foo',
            columns: [
                DB::integer('bar'),
            ],
            primary_key: DB::primaryKey(columns: ['b[a]r'])
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema());
    }

    public function testTableIndexesAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "foo"."in[d]ex": "in[d]ex" contains invalid characters ([]).');

        $table = DB::table(
            name: 'foo',
            columns: [
                DB::integer('bar')->autoIncrement(),
            ],
            primary_key: DB::primaryKey(columns: ['bar']),
            indexes: [DB::index(name: 'in[d]ex', columns: ['bar'])],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema());
    }

    public function testTableIndexIsPrefixOfOtherIndex(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "table"."ix2" is a prefix of "ix1".');

        $table = DB::table(
            name: 'table',
            columns: [
                DB::integer('id')->autoIncrement(),
                DB::integer('foo'),
                DB::integer('bar'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::index(name: 'ix1', columns: ['foo', 'bar']),
                DB::index(name: 'ix2', columns: ['foo']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema());
    }

    public function testTableForeignKeysAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "foo"."f[k]": "f[k]" contains invalid characters ([]).');

        $table = DB::table(
            name: 'foo',
            columns: [
                DB::integer('bar')->autoIncrement(),
            ],
            primary_key: DB::primaryKey(columns: ['bar']),
            foreign_keys: [
                DB::foreignKey(name: 'f[k]', columns: ['bar'], foreign_table: 'foo', foreign_columns: ['bar']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table]));
    }

    public function testValidPrimaryKey(): void
    {
        $this->expectNotToPerformAssertions();

        $table       = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'foo')->autoIncrement(), DB::integer(name: 'bar')],
        );
        $primary_key = DB::primaryKey(columns: ['foo']);

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testPrimaryKeyColumnsMustBeUnique(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Primary key on "table" has duplicate columns: "foo" and "Foo".');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $primary_key = DB::primaryKey(columns: ['foo', 'bar', 'Foo']);

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testPrimaryKeyColumnsAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Primary key on "table": "f[o]o" contains invalid characters ([]).');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $primary_key = DB::primaryKey(columns: ['f[o]o']);

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testPrimaryKeyColumnsExist(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Primary key on "table": column "baz" does not exist.');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $primary_key = DB::primaryKey(columns: ['baz']);

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testValidIndex(): void
    {
        $this->expectNotToPerformAssertions();

        $table = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $index = DB::index(name: 'index', columns: ['foo', 'bar']);

        $validator = new Validator();
        $validator->validateIndex(index: $index, table: $table);
    }

    public function testIndexIdentifiersAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "table"."in[d]ex": "in[d]ex" contains invalid characters ([]).');

        $table = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $index = DB::index(name: 'in[d]ex', columns: ['foo']);

        $validator = new Validator();
        $validator->validateIndex(index: $index, table: $table);
    }

    public function testIndexColumnsMustBeUnique(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "table"."index" has duplicate columns: "foo" and "foo".');

        $table = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $index = DB::index(name: 'index', columns: ['foo', 'bar', 'foo']);

        $validator = new Validator();
        $validator->validateIndex(index: $index, table: $table);
    }

    public function testIndexColumnsAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "table"."index": "f[o]o" contains invalid characters ([]).');

        $table = DB::table(name: 'table');
        $index = DB::index(name: 'index', columns: ['f[o]o']);

        $validator = new Validator();
        $validator->validateIndex(index: $index, table: $table);
    }

    public function testIndexColumnsExist(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Index "table"."index": column "baz" does not exist.');

        $table = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $index = DB::index(name: 'index', columns: ['baz']);

        $validator = new Validator();
        $validator->validateIndex(index: $index, table: $table);
    }

    public function testForeignKeyIdentifiersAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."f[k]": "f[k]" contains invalid characters ([]).');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'f[k]',
            columns: ['foo'],
            foreign_table: 'foreign',
            foreign_columns: ['foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyColumnsMustBeUnique(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk" has duplicate columns: "foo" and "foo".');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['foo', 'foo'],
            foreign_table: 'foreign',
            foreign_columns: ['foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyColumnsAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk": "f[o]o" contains invalid characters ([]).');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['f[o]o'],
            foreign_table: 'foreign',
            foreign_columns: ['foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyColumnsExist(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk": column "baz" does not exist.');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['baz'],
            foreign_table: 'foreign',
            foreign_columns: ['foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyForeignColumnsMustBeUnique(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk" references duplicate columns: "foo" and "foo".');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['foo'],
            foreign_table: 'foreign',
            foreign_columns: ['foo', 'foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyForeignColumnsAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk": "f[o]o" contains invalid characters ([]).');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['foo'],
            foreign_table: 'foreign',
            foreign_columns: ['f[o]o'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testForeignKeyForeignTableExists(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk" references non-existent table "bar".');

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'foo')->autoIncrement(), DB::integer(name: 'bar')],
            primary_key: DB::primaryKey(columns: ['foo']),
            foreign_keys: [
                DB::foreignKey(name: 'fk', columns: ['foo'], foreign_table: 'bar', foreign_columns: ['foo']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table]));
    }

    public function testForeignKeyForeignColumnsExist(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Foreign key "table"."fk": column "baz" does not exist.');

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['foo'],
            foreign_table: 'foreign',
            foreign_columns: ['baz'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testValidForeignKey(): void
    {
        $this->expectNotToPerformAssertions();

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign     = DB::table(name: 'foreign', columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['foo'],
            foreign_table: 'foreign',
            foreign_columns: ['foo'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign);
    }

    public function testSelfReferencingForeignKeyAllowsNoAction(): void
    {
        $this->expectNotToPerformAssertions();

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'id'), DB::integer(name: 'parent_id')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['parent_id'],
            foreign_table: 'table',
            foreign_columns: ['id'],
        );

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $table);
    }

    public function testSelfReferencingForeignKeyRejectsCascade(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": self-referencing foreign key "fk" must not use ON DELETE CASCADE'
        );

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'id'), DB::integer(name: 'parent_id')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['parent_id'],
            foreign_table: 'table',
            foreign_columns: ['id'],
        )->onDeleteCascade();

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $table);
    }

    public function testSelfReferencingForeignKeyRejectsSetNull(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": self-referencing foreign key "fk" must not use ON DELETE SET NULL'
        );

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'id'), DB::integer(name: 'parent_id')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['parent_id'],
            foreign_table: 'table',
            foreign_columns: ['id'],
        )->onDeleteSetNull();

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $table);
    }

    public function testSelfReferencingForeignKeyRejectsUpdateCascade(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": self-referencing foreign key "fk" must not use ON UPDATE CASCADE'
        );

        $table       = DB::table(name: 'table', columns: [DB::integer(name: 'id'), DB::integer(name: 'parent_id')]);
        $foreign_key = DB::foreignKey(
            name: 'fk',
            columns: ['parent_id'],
            foreign_table: 'table',
            foreign_columns: ['id'],
        )->onUpdateCascade();

        $validator = new Validator();
        $validator->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $table);
    }

    public function testAutoIncrementPrimaryKeyIsValid(): void
    {
        $this->expectNotToPerformAssertions();

        $primary_key = DB::primaryKey(columns: ['id']);

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: $primary_key,
        );

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testAutoIncrementPrimaryKeyRequiresAutoIncrement(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": single-column integer primary key "id" must be auto-increment'
        );

        $primary_key = DB::primaryKey(columns: ['id']);

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id')],
            primary_key: $primary_key,
        );

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testAutoIncrementPrimaryKeyAllowsCompositePrimaryKey(): void
    {
        $this->expectNotToPerformAssertions();

        $primary_key = DB::primaryKey(columns: ['foo', 'bar']);

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'foo'), DB::integer(name: 'bar')],
            primary_key: $primary_key,
        );

        $validator = new Validator();
        $validator->validatePrimaryKey(primary_key: $primary_key, table: $table);
    }

    public function testForeignKeyIndexesIsValid(): void
    {
        $this->expectNotToPerformAssertions();

        $other = DB::table(
            name: 'other',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id')->autoIncrement(), DB::integer(name: 'foo')],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'ix_foo', columns: ['foo'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk_foo', columns: ['foo'], foreign_table: 'other', foreign_columns: ['id']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table, $other]));
    }

    public function testForeignKeyIndexesRequiresBackingIndex(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": foreign key "fk_foo" on column(s) "foo" must have a backing index'
        );

        $other = DB::table(
            name: 'other',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id')->autoIncrement(), DB::integer(name: 'foo')],
            primary_key: DB::primaryKey(columns: ['id']),
            foreign_keys: [
                DB::foreignKey(name: 'fk_foo', columns: ['foo'], foreign_table: 'other', foreign_columns: ['id']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table, $other]));
    }

    public function testForeignKeyIndexesAcceptsPrefixIndex(): void
    {
        $this->expectNotToPerformAssertions();

        $other = DB::table(
            name: 'other',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id')->autoIncrement(), DB::integer(name: 'foo'), DB::integer(name: 'bar')],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [DB::index(name: 'ix_foo_bar', columns: ['foo', 'bar'])],
            foreign_keys: [
                DB::foreignKey(name: 'fk_foo', columns: ['foo'], foreign_table: 'other', foreign_columns: ['id']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table, $other]));
    }

    public function testForeignKeyPrimaryKeyCanBackForeignKey(): void
    {
        $this->expectNotToPerformAssertions();

        $other = DB::table(
            name: 'other',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'foo'), DB::integer(name: 'id')],
            primary_key: DB::primaryKey(columns: ['foo', 'id']),
            foreign_keys: [
                DB::foreignKey(name: 'fk_foo', columns: ['foo'], foreign_table: 'other', foreign_columns: ['id']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table, $other]));
    }

    public function testForeignKeyPrimaryKeyMustStartWithForeignKeyColumns(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "table": foreign key "fk_foo" on column(s) "foo" must have a backing index'
        );

        $other = DB::table(
            name: 'other',
            columns: [DB::integer(name: 'id')->autoIncrement()],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $table = DB::table(
            name: 'table',
            columns: [DB::integer(name: 'id'), DB::integer(name: 'foo')],
            primary_key: DB::primaryKey(columns: ['id', 'foo']),
            foreign_keys: [
                DB::foreignKey(name: 'fk_foo', columns: ['foo'], foreign_table: 'other', foreign_columns: ['id']),
            ],
        );

        $validator = new Validator();
        $validator->validateTable(table: $table, schema: new Schema(tables: [$table, $other]));
    }

    public function testSchemaTablesAreUnique(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Schema contains duplicate tables: "foo" and "Foo".');

        $validator = new Validator();
        $validator->validateSchema(schema: new Schema(tables: [DB::table('foo'), DB::table(name: 'Foo')]));
    }

    public function testSchemaIndexNamesAreUnique(): void
    {
        $this->expectException(InvalidSchema::class);

        $message = 'Schema contains duplicate index names: "table1"."ix_name" and "table2"."IX_NAME".';

        $this->expectExceptionMessageExact($message);

        $table1 = DB::table(
            name: 'table1',
            columns: [DB::integer(name: 'foo')],
            primary_key: DB::primaryKey(columns: ['foo']),
            indexes: [DB::index(name: 'ix_name', columns: ['foo'])],
        );

        $table2 = DB::table(
            name: 'table2',
            columns: [DB::integer(name: 'bar')],
            primary_key: DB::primaryKey(columns: ['bar']),
            indexes: [DB::index(name: 'IX_NAME', columns: ['bar'])],
        );

        $validator = new Validator();
        $validator->validateSchema(schema: new Schema(tables: [$table1, $table2]));
    }

    public function testSchemaTablesAreValidated(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact('Table "ta[b]le" contains invalid characters ([]).');

        $validator = new Validator();
        $validator->validateSchema(schema: new Schema([DB::table(name: 'ta[b]le')]));
    }
}
