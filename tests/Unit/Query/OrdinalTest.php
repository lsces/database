<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\Ordinal;
use Fisharebest\TestDatabase\AbstractTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Ordinal::class)]
#[CoversClass(DB::class)]
class OrdinalTest extends AbstractTestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidPositions(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    public function testOrdinalPosition(): void
    {
        $ordinal = DB::ordinal(position: 2);

        self::assertSame(2, $ordinal->position);
    }

    #[DataProvider('invalidPositions')]
    public function testRejectsInvalidPosition(int $position): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ORDER BY ordinal must be greater than zero');

        self::assertSame($position, DB::ordinal(position: $position)->position);
    }
}
