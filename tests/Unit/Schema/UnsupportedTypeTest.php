<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(UnsupportedType::class)]
#[CoversClass(ValueObject::class)]
class UnsupportedTypeTest extends AbstractTestCase
{
    public function testUnsupportedTypePropertiesMatchConstructorArguments(): void
    {
        $column = new UnsupportedType(name: 'id', type: 'weird');

        self::assertSame('id', $column->getName());
        self::assertSame('weird', $column->getType());
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        $column = $column->notNull();
        self::assertTrue($column->isNotNull());
        self::assertFalse($column->isNull());

        $column = $column->null();
        self::assertFalse($column->isNotNull());
        self::assertTrue($column->isNull());

        // @phpstan-ignore staticMethod.alreadyNarrowedType (Always null, but called for test-coverage)
        self::assertNull($column->getDefault());
    }

    public function testUnsupportedTypesAreAlwaysUnequal(): void
    {
        $column    = new UnsupportedType(name: 'id');
        $same      = new UnsupportedType(name: 'id');
        $different = new UnsupportedType(name: 'id2');

        // Unknown types are always unequal to any other column, even if all properties are the same.
        self::assertTrue($column->notEquals(other: $same));
        self::assertTrue($column->notEquals(other: $different));
    }
}
