<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Pluck;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;
use RuntimeException;

#[CoversClass(Pluck::class)]
class PluckTest extends AbstractTestCase
{
    public function testValueReturnsNullWhenNoPropertiesSet(): void
    {
        $pluck = new Pluck();

        self::assertNull($pluck->value());
    }

    public function testValueReturnsString(): void
    {
        $pluck = new Pluck();
        $pluck->__set('name', 'hello');

        self::assertSame('hello', $pluck->value());
    }

    public function testValueReturnsInt(): void
    {
        $pluck = new Pluck();
        $pluck->__set('count', 42);

        self::assertSame(42, $pluck->value());
    }

    public function testValueReturnsFloat(): void
    {
        $pluck = new Pluck();
        $pluck->__set('price', 3.14);

        self::assertSame(3.14, $pluck->value());
    }

    public function testValueReturnsNull(): void
    {
        $pluck = new Pluck();
        $pluck->__set('empty', null);

        self::assertNull($pluck->value());
    }

    public function testValueThrowsOnInvalidType(): void
    {
        $pluck = new Pluck();
        $pluck->__set('data', ['unexpected']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Expected bool|float|int|string|null for value, got array');

        $void = $pluck->value();
    }

    public function testKeyReturnsString(): void
    {
        $pluck = new Pluck();
        $pluck->__set('value', 'first');
        $pluck->__set('key', 'my-key');

        self::assertSame('my-key', $pluck->key());
    }

    public function testKeyReturnsInt(): void
    {
        $pluck = new Pluck();
        $pluck->__set('value', 'first');
        $pluck->__set('key', 7);

        self::assertSame(7, $pluck->key());
    }

    public function testKeyThrowsWhenNoSecondColumn(): void
    {
        $pluck = new Pluck();
        $pluck->__set('value', 'only-one');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Expected int|string for key, got null');

        $void = $pluck->key();
    }

    public function testKeyThrowsOnInvalidType(): void
    {
        $pluck = new Pluck();
        $pluck->__set('value', 'first');
        $pluck->__set('key', 3.14);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Expected int|string for key, got float');

        $void = $pluck->key();
    }

    public function testMultipleColumnsUsesPositionalOrder(): void
    {
        $pluck = new Pluck();
        $pluck->__set('name', 'Alice');
        $pluck->__set('id', 1);
        $pluck->__set('extra', 'ignored');

        self::assertSame('Alice', $pluck->value());
        self::assertSame(1, $pluck->key());
    }
}
