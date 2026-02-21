<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(TextType::class)]
#[CoversClass(ValueObject::class)]
class TextTypeTest extends AbstractTestCase
{
    public function testTextTypePropertiesMatchConstructorArguments(): void
    {
        $column = new TextType(name: 'id');

        self::assertSame('id', $column->getName());
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        // @phpstan-ignore staticMethod.alreadyNarrowedType (Always null, but called for test-coverage)
        self::assertNull($column->getDefault());

        $column = $column->notNull();
        self::assertTrue($column->isNotNull());
        self::assertFalse($column->isNull());

        $column = $column->null();
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());
    }

    public function testEquality(): void
    {
        $foo = DB::text(name: 'id');
        $bar = DB::text(name: 'id');
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::text(name: 'id1');
        $bar = DB::text(name: 'id2');
        self::assertTrue($foo->notEquals(other: $bar));

        $bar = $foo->notNull();
        self::assertTrue($foo->notEquals(other: $bar));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::text(name: 'id');
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
