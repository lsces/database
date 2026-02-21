<?php

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class InsertOrUpdateTest extends AbstractIntegrationTestCase
{
    protected function populateDatabase(): void
    {
    }

    protected function schema(): Schema
    {
        return DB::schema([
            DB::table(
                name: 'counters',
                columns: [
                    DB::varchar('site', 20)->notNull(),
                    DB::varchar('page', 20)->notNull(),
                    DB::varchar('code', 20)->notNull(),
                    DB::integer('hits')->notNull(),
                    DB::varchar('label', 20),
                ],
                primary_key: DB::primaryKey(['site', 'page']),
                indexes: [DB::unique('counter_code', ['code'])],
            ),
        ]);
    }

    public function testCompositeKeyAndIndependentValues(): void
    {
        $query = DB::query('counters');
        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 1, 'label' => 'initial'],
            ['hits' => 9],
        );
        self::assertSame(1, $query->whereEqual('code', 'about')->value('hits'));

        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 1, 'label' => 'replacement'],
            ['hits' => 9],
        );
        self::assertSame(9, $query->whereEqual('code', 'about')->value('hits'));
        self::assertSame('initial', $query->whereEqual('code', 'about')->value('label'));
        self::assertSame(1, $query->count());
    }

    public function testDefaultsUpdateValues(): void
    {
        $query = DB::query('counters');
        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 1, 'label' => 'initial'],
        );
        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 3, 'label' => null],
        );

        self::assertSame(3, $query->whereEqual('code', 'about')->value('hits'));
        self::assertNull($query->whereEqual('code', 'about')->value('label'));
        self::assertSame(1, $query->count());
    }

    public function testInsertExpressionsAndDefaultUpdateExpression(): void
    {
        $query = DB::query('counters');
        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            [
                'code' => DB::raw('UPPER(?)', ['about']),
                'hits' => DB::raw('COALESCE(?, 2)', [null]),
                'label' => DB::raw("'first'"),
            ],
        );

        self::assertSame('ABOUT', $query->whereEqual('site', 'home')->value('code'));
        self::assertSame(2, $query->whereEqual('site', 'home')->value('hits'));
        self::assertSame('first', $query->whereEqual('site', 'home')->value('label'));

        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => DB::raw('UPPER(?)', ['about']), 'hits' => DB::raw('COALESCE(?, 7)', [null])],
        );

        self::assertSame(7, $query->whereEqual('site', 'home')->value('hits'));
        self::assertSame(1, $query->count());
    }

    public function testIncrementsExistingRowWithoutApplyingUpdateOnInsert(): void
    {
        $query = DB::query('counters');
        $increment = ['hits' => new FunctionExpression('%s + %s', [DB::column('hits'), DB::value(2)])];
        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 10],
            $increment,
        );
        self::assertSame(10, $query->whereEqual('code', 'about')->value('hits'));

        $query->insertOrUpdate(
            ['site' => 'home', 'page' => 'about'],
            ['code' => 'about', 'hits' => 10],
            $increment,
        );
        self::assertSame(12, $query->whereEqual('code', 'about')->value('hits'));
        self::assertSame(1, $query->count());
    }

    public function testMatchesSecondaryUniqueKey(): void
    {
        $query = DB::query('counters');
        $query->insertOrUpdate(
            ['code' => 'about'],
            ['site' => 'home', 'page' => 'about', 'hits' => 1],
        );
        $query->insertOrUpdate(
            ['code' => 'about'],
            ['site' => 'home', 'page' => 'about', 'hits' => 1],
            ['hits' => 5],
        );

        self::assertSame(5, $query->whereEqual('code', 'about')->value('hits'));
        self::assertSame('home', $query->whereEqual('code', 'about')->value('site'));
        self::assertSame(1, $query->count());
    }
}
