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

#[CoversNothing]
class CaseExpressionTest extends AbstractIntegrationTestCase
{
    #[Override]
    protected function schema(): Schema
    {
        return DB::schema([
            DB::table(name: 'case_test', columns: [
                DB::integer('id'),
                DB::integer('number'),
                DB::varchar('name', 50),
                DB::varchar('result', 50),
            ]),
        ]);
    }

    #[Override]
    protected function populateDatabase(): void
    {
    }

    public function testCaseExpressions(): void
    {
        DB::connection()->setStatementCache(null);
        DB::query('case_test')->insert(['id' => 1, 'number' => 1, 'name' => 'Alice']);
        DB::query('case_test')->insert(['id' => 2, 'number' => null, 'name' => 'Bob']);
        DB::query('case_test')->insert(['id' => 3, 'number' => 3, 'name' => 'Eve']);
        DB::query('case_test')->insert(['id' => 4, 'number' => 4, 'name' => 'X']);

        $simple = DB::case('number')->when(1, 'one')->when(3, 'three')->otherwise('other');
        self::assertSame('one', DB::query('case_test')->whereEqual('id', 1)->value($simple));
        self::assertSame('other', DB::query('case_test')->whereEqual('id', 2)->value($simple));
        self::assertSame('three', DB::query('case_test')->whereEqual('id', 3)->value($simple));

        $searched = DB::caseWhen(
            static fn ($q) => $q->whereEqual('number', 1)->orWhereNull('number'),
            'missing',
        )->when(
            static fn ($q) => $q->whereIn(DB::substring('name', 1, 1), ['A', 'E', 'I', 'O', 'U'])
                ->whereGreaterThan(DB::length('name'), 1),
            'vowel',
        )->otherwise('other');

        self::assertSame('missing', DB::query('case_test')->whereEqual('id', 1)->value($searched));
        self::assertSame('missing', DB::query('case_test')->whereEqual('id', 2)->value($searched));
        self::assertSame('vowel', DB::query('case_test')->whereEqual('id', 3)->value($searched));
        self::assertSame('other', DB::query('case_test')->whereEqual('id', 4)->value($searched));
        DB::query('case_test')->whereEqual('id', 3)->update(['result' => $searched]);
        self::assertSame('vowel', DB::query('case_test')->whereEqual('id', 3)->value('result'));
        self::assertNull(DB::query('case_test')->whereEqual('id', 2)->value(DB::case('number')->when(1, 'one')));
        self::assertNull(DB::query('case_test')->whereEqual('id', 1)
            ->value(DB::case('number')->when(1, null)->otherwise('other')));
        self::assertSame('Eve', DB::query('case_test')->whereEqual('id', 3)
            ->value(DB::case('number')->when(3, DB::column('name'))->otherwise(DB::value('other'))));
        $numeric = DB::case('number')->when(1, 10)->otherwise(20);
        self::assertSame(1, (int) DB::query('case_test')->whereEqual($numeric, 10)->value('id'));
        self::assertSame('one', DB::query('case_test')->whereEqual('id', 1)
            ->value(DB::case(DB::value(1))->when(1, 'one')->otherwise('other')));
    }
}
