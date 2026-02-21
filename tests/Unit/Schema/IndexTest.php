<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\ValueObject;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Index::class)]
#[CoversClass(ValueObject::class)]
class IndexTest extends AbstractTestCase
{
    public function testColumnListMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Column list must not be empty.');

        new Index(name: 'ix1', columns: [], unique: false);
    }

    public function testIndexPropertiesMatchConstructorArguments(): void
    {
        $index = new Index(
            name: 'ix1',
            columns: ['foo', 'bar'],
            unique: false,
        );

        self::assertSame('ix1', $index->getName());
        self::assertSame(['foo', 'bar'], $index->getColumns());
        self::assertTrue($index->isNotUnique());
        self::assertFalse($index->isUnique());

        $index = new Index(
            name: 'ix1',
            columns: ['foo', 'bar'],
            unique: true,
        );

        self::assertTrue($index->isUnique());
        self::assertFalse($index->isNotUnique());
    }

    public function testColumnListMustBeAList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Columns must be a list.');
        new Index(name: 'ix1', columns: ['a' => 'foo', 2 => 'bar'], unique: true);
    }

    public function testWithPrefix(): void
    {
        $index = DB::index(name: 'foo', columns: ['col1'])->withPrefix(prefix: 'pfx_');

        self::assertSame('pfx_foo', $index->getName());
    }

    public function testWithoutPrefix(): void
    {
        $index = DB::index(name: 'pfx_foo', columns: ['col1'])->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $index->getName());

        $index = DB::index(name: 'foo', columns: ['col1'])->withoutPrefix(prefix: 'pfx_');

        self::assertSame('foo', $index->getName());
    }

    public function testEquality(): void
    {
        $foo = DB::index(name: 'foo', columns: ['col1', 'col2']);
        $bar = DB::index(name: 'foo', columns: ['col1', 'col2']);
        self::assertTrue($foo->equals(other: $bar));

        $foo = DB::index(name: 'foo', columns: ['col1', 'col2']);
        $bar = DB::index(name: 'bar', columns: ['col1', 'col2']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::index(name: 'foo', columns: ['col1', 'col2']);
        $bar = DB::unique(name: 'foo', columns: ['col1', 'col2']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::index(name: 'foo', columns: ['col1', 'col2']);
        $bar = DB::index(name: 'foo', columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::index(name: 'foo', columns: ['col1']);
        $bar = DB::index(name: 'foo', columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));

        $foo = DB::index(name: 'foo', columns: ['col2']);
        $bar = DB::index(name: 'foo', columns: ['col2', 'col1']);
        self::assertTrue($foo->notEquals(other: $bar));
    }

    /**
     * @return array<string,array{Index,Index,bool}>
     */
    public static function prefixDataProvider(): array
    {
        return [
            'exact match - single column'            => [
                new Index(name: 'idx1', columns: ['col1'], unique: false),
                new Index(name: 'idx2', columns: ['col1'], unique: false),
                true,
            ],
            'exact match - multiple columns'         => [
                new Index(name: 'idx1', columns: ['col1', 'col2'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: false),
                true,
            ],
            'prefix - one column of two'             => [
                new Index(name: 'idx1', columns: ['col1'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: false),
                true,
            ],
            'prefix - two columns of three'          => [
                new Index(name: 'idx1', columns: ['col1', 'col2'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2', 'col3'], unique: false),
                true,
            ],
            'not a prefix - different first column'  => [
                new Index(name: 'idx1', columns: ['col1'], unique: false),
                new Index(name: 'idx2', columns: ['col2'], unique: false),
                false,
            ],
            'not a prefix - different second column' => [
                new Index(name: 'idx1', columns: ['col1', 'col2'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col3'], unique: false),
                false,
            ],
            'not a prefix - longer than target'      => [
                new Index(name: 'idx1', columns: ['col1', 'col2', 'col3'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: false),
                false,
            ],
            'unique index prefix of non-unique'      => [
                new Index(name: 'idx1', columns: ['col1'], unique: true),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: false),
                false,
            ],
            'unique index prefix of unique'          => [
                new Index(name: 'idx1', columns: ['col1'], unique: true),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: true),
                true,
            ],
            'non-unique index prefix of unique'      => [
                new Index(name: 'idx1', columns: ['col1'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: true),
                true,
            ],
            'non-unique index prefix of non-unique'  => [
                new Index(name: 'idx1', columns: ['col1'], unique: false),
                new Index(name: 'idx2', columns: ['col1', 'col2'], unique: false),
                true,
            ],
        ];
    }

    #[DataProvider('prefixDataProvider')]
    public function testPrefixOfOtherIndex(Index $x, Index $y, bool $is_prefix): void
    {
        self::assertSame($is_prefix, $x->isCoveredBy(index: $y));
    }

    public function testInequalityWithDifferentType(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageExact('Comparing a value object with a different type is probably an error.');

        $foo = DB::index(name: 'id', columns: ['foo']);
        $bar = new UnsupportedType(name: 'id');

        $void = $foo->equals(other: $bar);
    }
}
