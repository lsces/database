<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use SortDirection;

#[CoversNothing]
class OrdinalOrderTest extends AbstractIntegrationTestCase
{
    #[Override]
    protected function schema(): Schema
    {
        return DB::schema([
            DB::table(name: 'ordinal_test', columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'score'),
            ]),
        ]);
    }

    #[Override]
    protected function populateDatabase(): void
    {
    }

    public function testOrderByOrdinal(): void
    {
        DB::connection()->setStatementCache(null);
        DB::query('ordinal_test')->insert(['id' => 1, 'score' => 30]);
        DB::query('ordinal_test')->insert(['id' => 2, 'score' => 10]);
        DB::query('ordinal_test')->insert(['id' => 3, 'score' => 20]);
        DB::query('ordinal_test')->insert(['id' => 4, 'score' => 20]);

        $row = new class {
            public int $id;
            public int $score;
        };
        $query = DB::query('ordinal_test')->select('id', 'score');
        $ascending = $query->orderBy(DB::ascending(DB::ordinal(2)), DB::descending('id'))->get($row::class);
        $descending = $query->orderBy(
            DB::order(DB::ordinal(2), SortDirection::Descending),
            DB::ascending('id'),
        )->get($row::class);

        self::assertSame([2, 4, 3, 1], array_column($ascending, 'id'));
        self::assertSame([1, 3, 4, 2], array_column($descending, 'id'));

        $union = $query->whereEqual('id', 1)->unionAll($query->whereGreaterThan('id', 1))
            ->orderBy(DB::descending(DB::ordinal(2)), DB::ascending(DB::ordinal(1)))->get($row::class);
        self::assertSame([1, 3, 4, 2], array_column($union, 'id'));
    }
}
