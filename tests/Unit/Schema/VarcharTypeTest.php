<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use Fisharebest\Database\Schema\VarcharType;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(VarcharType::class)]
#[CoversClass(ValueObject::class)]
class VarcharTypeTest extends AbstractTestCase
{
    public function testVarcharTypePropertiesMatchConstructorArguments(): void
    {
        $column = new VarcharType(name: 'id', length: 32);

        self::assertSame('id', $column->getName());
        self::assertSame(32, $column->getLength());
        self::assertNull($column->getDefault());
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        $column = $column->default('xyz');
        self::assertSame('xyz', $column->getDefault());

        $column = $column->notNull();
        self::assertTrue($column->isNotNull());
        self::assertFalse($column->isNull());

        $column = $column->null();
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());
    }

    public function testLengthMustBeAtLeastOne(): void
    {
        $column = new VarcharType(name: 'id', length: 1);
        self::assertSame(1, $column->getLength());
    }

    public function testEquality(): void
    {
        $foo = DB::varchar(name: 'id', length: 32);
        $bar = DB::varchar(name: 'id', length: 32);
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::varchar(name: 'id1', length: 32);
        $bar = DB::varchar(name: 'id2', length: 32);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::varchar(name: 'id', length: 32);
        $bar = DB::varchar(name: 'id', length: 255);
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->notNull();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->default(default: 'hello');
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::varchar(name: 'id', length: 32);
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
