<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\FloatType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(FloatType::class)]
#[CoversClass(ValueObject::class)]
class FloatTypeTest extends AbstractTestCase
{
    public function testFloatTypePropertiesMatchConstructorArguments(): void
    {
        $column = new FloatType(name: 'id');

        self::assertSame('id', $column->getName());
        self::assertNull($column->getDefault());
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        $column = $column->default(1.23);
        self::assertSame(1.23, $column->getDefault());

        $column = $column->notNull();
        self::assertTrue($column->isNotNull());
        self::assertFalse($column->isNull());

        $column = $column->null();
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());
    }

    public function testEquality(): void
    {
        $foo = DB::float(name: 'id');
        $bar = DB::float(name: 'id');
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::float(name: 'id1');
        $bar = DB::float(name: 'id2');
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->notNull();
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->default(default: 1.23);
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::float(name: 'id');
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
