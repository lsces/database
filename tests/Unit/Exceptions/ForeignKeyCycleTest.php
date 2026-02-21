<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Exceptions;

use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\ForeignKeyCycle;
use AssertionError;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ForeignKeyCycle::class)]
class ForeignKeyCycleTest extends AbstractTestCase
{
    public function testException(): void
    {
        $table1 = DB::table(name: 'foo');
        $table2 = DB::table(name: 'bar');

        $exception = new ForeignKeyCycle(tables: [$table1, $table2]);

        self::assertSame('Foreign key cycle detected in tables: bar, foo', $exception->getMessage());

        $tables = $exception->getTables();
        self::assertCount(2, $tables);
        self::assertSame($table1, $tables[0]);
        self::assertSame($table2, $tables[1]);
    }
}
