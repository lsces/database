<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Action;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ForeignKey::class)]
#[CoversClass(ValueObject::class)]
class ForeignKeyTest extends AbstractTestCase
{
    public function testColumnListMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Column list must not be empty.');

        new ForeignKey(name: 'fk_foo', columns: [], foreign_table: 'bar', foreign_columns: ['col']);
    }

    public function testForeignColumnListMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Foreign column list must not be empty.');

        new ForeignKey(name: 'fk_foo', columns: ['col'], foreign_table: 'bar', foreign_columns: []);
    }

    public function testColumnListsMustBeLists(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Columns must be a list.');

        new ForeignKey(name: 'fk_foo', columns: ['a' => 'col'], foreign_table: 'bar', foreign_columns: ['a' => 'col']);
    }

    public function testForeignColumnListMustBeAList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Foreign columns must be a list.');

        new ForeignKey(name: 'fk_foo', columns: ['col'], foreign_table: 'bar', foreign_columns: [2 => 'col']);
    }

    public function testForeignKey(): void
    {
        $foreign_key = new ForeignKey(
            name: 'fk_foo',
            columns: ['col1', 'col2'],
            foreign_table: 'bar',
            foreign_columns: ['col3', 'col4'],
        );

        self::assertSame('fk_foo', $foreign_key->getName());
        self::assertSame(['col1', 'col2'], $foreign_key->getColumns());
        self::assertSame('bar', $foreign_key->getForeignTable());
        self::assertSame(['col3', 'col4'], $foreign_key->getForeignColumns());
        self::assertSame(Action::NoAction, $foreign_key->getOnUpdate());
        self::assertSame(Action::NoAction, $foreign_key->getOnDelete());

        $foreign_key = $foreign_key->onUpdateCascade();
        self::assertSame(Action::Cascade, $foreign_key->getOnUpdate());

        $foreign_key = $foreign_key->onUpdateSetNull();
        self::assertSame(Action::SetNull, $foreign_key->getOnUpdate());

        $foreign_key = $foreign_key->onDeleteCascade();
        self::assertSame(Action::Cascade, $foreign_key->getOnDelete());

        $foreign_key = $foreign_key->onDeleteSetNull();
        self::assertSame(Action::SetNull, $foreign_key->getOnDelete());
    }

    public function testWithPrefix(): void
    {
        $foreign_key = DB::foreignKey(
            name: 'foo',
            columns: ['col1', 'col2'],
            foreign_table: 'bar',
            foreign_columns: ['col1', 'col2'],
        )->withPrefix(prefix: 'pfx_');

        self::assertSame('pfx_foo', $foreign_key->getName());
        self::assertSame('pfx_bar', $foreign_key->getForeignTable());
    }

    public function testWithoutPrefix(): void
    {
        $foreign_key = DB::foreignKey(
            name: 'pfx_foo',
            columns: ['col1', 'col2'],
            foreign_table: 'pfx_bar',
            foreign_columns: ['col1', 'col2'],
        )->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $foreign_key->getName());
        self::assertSame('bar', $foreign_key->getForeignTable());

        $foreign_key = DB::foreignKey(
            name: 'foo',
            columns: ['col1', 'col2'],
            foreign_table: 'bar',
            foreign_columns: ['col1', 'col2'],
        )->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $foreign_key->getName());
        self::assertSame('bar', $foreign_key->getForeignTable());
    }

    public function testEquality(): void
    {
        $foo = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        $bar = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        $bar = DB::foreignKey(name: 'bar', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        $bar = DB::foreignKey(name: 'foo', columns: ['d'], foreign_table: 't', foreign_columns: ['c']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        $bar = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 'u', foreign_columns: ['c']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['c']);
        $bar = DB::foreignKey(name: 'foo', columns: ['c'], foreign_table: 't', foreign_columns: ['d']);
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->onUpdateCascade();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->onUpdateSetNull();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->onDeleteCascade();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->onDeleteSetNull();
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::foreignKey(name: 'fk1', columns: ['id'], foreign_table: 'foo', foreign_columns: ['id']);
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
