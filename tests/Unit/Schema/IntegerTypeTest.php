<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(IntegerType::class)]
#[CoversClass(ValueObject::class)]
class IntegerTypeTest extends AbstractTestCase
{
    public function testIntegerTypePropertiesMatchConstructorArguments(): void
    {
        $column = new IntegerType(name: 'id');

        self::assertSame('id', $column->getName());
        self::assertNull($column->getDefault());
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());
        self::assertFalse($column->isAutoIncrement());

        $column = $column->default(default: 4);
        self::assertSame(4, $column->getDefault());

        $column = $column->notNull();
        self::assertTrue($column->isNotNull());
        self::assertFalse($column->isNull());

        $column = $column->null();
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        $column = $column->autoIncrement();
        self::assertTrue($column->isAutoIncrement());
    }

    public function testEquality(): void
    {
        $foo = DB::integer(name: 'id');
        $bar = DB::integer(name: 'id');
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::integer(name: 'id1');
        $bar = DB::integer(name: 'id2');
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->notNull();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->default(default: 123);
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->autoIncrement();
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::integer(name: 'id');
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
