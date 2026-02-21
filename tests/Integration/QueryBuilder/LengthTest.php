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

use function str_repeat;

#[CoversNothing]
class LengthTest extends AbstractIntegrationTestCase
{
    #[Override]
    protected function schema(): Schema
    {
        return DB::schema([
            DB::table(name: 'length_test', columns: [
                DB::integer(name: 'id'),
                DB::varchar(name: 'value', length: 100),
                DB::text(name: 'long_value'),
            ]),
        ]);
    }

    #[Override]
    protected function populateDatabase(): void
    {
    }

    public function testLengthCountsUnicodeCodePointsAndTrailingSpaces(): void
    {
        DB::connection()->setStatementCache(null);

        $values = [
            1 => '',
            2 => 'abc',
            3 => 'é漢😀  ',
            4 => 'é',
            5 => '   ',
            6 => null,
        ];

        foreach ($values as $id => $value) {
            DB::query('length_test')->insert([
                'id'         => $id,
                'value'      => $value,
                'long_value' => str_repeat('é', 9000) . ' ',
            ]);
        }

        foreach ([1 => 0, 2 => 3, 3 => 5, 4 => 2, 5 => 3, 6 => null] as $id => $expected) {
            $query = DB::query('length_test')->whereEqual('id', $id);
            $length = $query->value(DB::length('value'));

            if ($expected === null) {
                self::assertNull($length);
            } else {
                self::assertNotNull($length);
                self::assertSame($expected, (int) $length);
            }
        }

        self::assertSame(9001, (int) DB::query('length_test')->whereEqual('id', 1)->value(DB::length('long_value')));
        self::assertSame(5, (int) DB::query('length_test')
            ->whereEqual('id', 3)
            ->value(DB::length(DB::coalesce(DB::column('value'), DB::value('fallback')))));
        self::assertSame(3, (int) DB::query('length_test')
            ->whereEqual(DB::length(DB::coalesce(DB::column('value'), DB::value('fallback'))), 5)
            ->value('id'));
    }
}
