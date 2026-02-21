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
class ArithmeticTest extends AbstractIntegrationTestCase
{
    #[Override]
    protected function schema(): Schema
    {
        return DB::schema([
            DB::table(name: 'arithmetic_test', columns: [
                DB::integer(name: 'id'),
                DB::integer(name: 'amount'),
                DB::varchar(name: 'name', length: 30),
            ]),
        ]);
    }

    #[Override]
    protected function populateDatabase(): void
    {
    }

    public function testArithmeticExpressions(): void
    {
        DB::connection()->setStatementCache(null);
        DB::query('arithmetic_test')->insert(['id' => 1, 'amount' => 8, 'name' => 'é漢😀']);
        DB::query('arithmetic_test')->insert(['id' => 2, 'amount' => null, 'name' => null]);

        $query = DB::query('arithmetic_test')->whereEqual('id', 1);
        $amount = DB::column('amount');

        self::assertSame(11, (int) $query->value(DB::add($amount, DB::value(3))));
        self::assertSame(5, (int) $query->value(DB::subtract($amount, DB::value(3))));
        self::assertSame(24, (int) $query->value(DB::multiply($amount, DB::value(3))));
        self::assertSame(4, (int) $query->value(DB::divide($amount, DB::value(2))));
        self::assertSame(2, (int) $query->value(DB::subtract(DB::length('name'), DB::value(1))));
        self::assertSame(5, (int) $query->value(DB::add(DB::value(2), DB::value(3))));
        self::assertEqualsWithDelta(4.0, (float) $query->value(DB::divide($amount, DB::value(2.0))), 0.00001);
        self::assertEqualsWithDelta(12.0, (float) $query->value(DB::multiply($amount, DB::value(1.5))), 0.00001);
        self::assertEqualsWithDelta(2.5, (float) $query->value(DB::multiply(
            DB::add(DB::value(0.5), DB::value(0.75)),
            DB::value(2),
        )), 0.00001);

        $nested = DB::multiply(
            DB::subtract($amount, DB::value(3)),
            DB::add(DB::column('id'), DB::value(1)),
        );
        self::assertSame(10, (int) $query->value($nested));
        self::assertSame(1, (int) DB::query('arithmetic_test')->whereEqual($nested, 10)->value('id'));
        self::assertNull(DB::query('arithmetic_test')
            ->whereEqual('id', 2)
            ->value(DB::add($amount, DB::value(1))));
    }

    public function testModulusExpressions(): void
    {
        DB::connection()->setStatementCache(null);
        DB::query('arithmetic_test')->insert(['id' => 1, 'amount' => 8]);
        DB::query('arithmetic_test')->insert(['id' => 2, 'amount' => -8]);
        DB::query('arithmetic_test')->insert(['id' => 3, 'amount' => null]);

        $amount = DB::column('amount');
        $expression = DB::modulus($amount, DB::value(3));
        $positive = DB::query('arithmetic_test')->whereEqual('id', 1);
        $negative = DB::query('arithmetic_test')->whereEqual('id', 2);

        self::assertSame(2, (int) $positive->value($expression));
        self::assertSame(-2, (int) $negative->value($expression));
        self::assertNull(DB::query('arithmetic_test')->whereEqual('id', 3)->value($expression));
        self::assertSame(1, (int) $positive->value(DB::modulus(DB::value(7), DB::value(3))));

        $nested = DB::modulus(DB::add($amount, DB::value(5)), DB::add(DB::value(2), DB::value(1)));
        self::assertSame(1, (int) $positive->value($nested));
        self::assertSame(1, (int) DB::query('arithmetic_test')->whereEqual($nested, 1)->value('id'));
        self::assertSame(3, (int) $positive->value(DB::add($expression, DB::value(1))));
    }
}
