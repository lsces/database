<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(PrimaryKey::class)]
#[CoversClass(ValueObject::class)]
class PrimaryKeyTest extends AbstractTestCase
{
    public function testColumnListMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Column list must not be empty.');

        new PrimaryKey(columns: []);
    }

    public function testPrimaryKey(): void
    {
        $primary_key = new PrimaryKey(columns: ['foo', 'bar']);
        self::assertSame(['foo', 'bar'], $primary_key->getColumns());
    }

    public function testColumnListMustBeAList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Columns must be a list.');
        new PrimaryKey(columns: ['a' => 'foo', 2 => 'bar']);
    }

    public function testEquality(): void
    {
        $foo = DB::primaryKey(columns: ['col1', 'col2']);
        $bar = DB::primaryKey(columns: ['col1', 'col2']);
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::primaryKey(columns: ['col1', 'col2']);
        $bar = DB::primaryKey(columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::primaryKey(columns: ['col1', 'col2']);
        $bar = DB::primaryKey(columns: ['col3', 'col4']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::primaryKey(columns: ['col1']);
        $bar = DB::primaryKey(columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::primaryKey(columns: ['col2']);
        $bar = DB::primaryKey(columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::primaryKey(columns: ['id']);
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
