<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(QueryBuilder::class)]
class DataManipulationTest extends AbstractIntegrationTestCase
{
    public function testCanInsertAndDeleteRow(): void
    {
        DB::query(table: 'departments')->insert(values: [
            'name' => 'Mountain Rescue',
        ]);

        $count = DB::query(table: 'departments')
            ->whereEqual(column: 'name', value: 'Mountain Rescue')
            ->count();

        self::assertSame(1, $count);

        DB::query(table: 'departments')
            ->whereEqual(column: 'name', value: 'Mountain Rescue')
            ->delete();

        $count = DB::query(table: 'departments')
            ->whereEqual(column: 'name', value: 'Mountain Rescue')
            ->count();

        self::assertSame(0, $count);
    }

    public function testCanBatchInsertAndDeleteRows(): void
    {
        DB::query(table: 'departments')->insertBatch(rows: [
            ['name' => 'Mountain Rescue'],
            ['name' => 'Marine Rescue'],
            ['name' => 'Cave Rescue'],
        ]);

        $count = DB::query(table: 'departments')
            ->whereLike(column: 'name', value: '% Rescue')
            ->count();

        self::assertSame(3, $count);

        DB::query(table: 'departments')
            ->whereLike(column: 'name', value: '% Rescue')
            ->delete();

        $count = DB::query(table: 'departments')
            ->whereLike(column: 'name', value: '% Rescue')
            ->count();

        self::assertSame(0, $count);
    }

    public function testCanDeleteLimitedRows(): void
    {
        DB::query(table: 'departments')->insertBatch(rows: [
            ['name' => 'Mountain Rescue'],
            ['name' => 'Marine Rescue'],
            ['name' => 'Cave Rescue'],
        ]);

        $query = DB::query(table: 'departments')->whereLike(column: 'name', value: '% Rescue');

        self::assertSame(2, $query->limit(2)->delete());
        self::assertSame(1, $query->count());
        self::assertSame(1, $query->limit(2)->delete());
        self::assertSame(0, $query->count());
    }

    public function testCanInsertIdentityColumnAndGetNextId(): void
    {
        $id = DB::query(table: 'departments')
            ->insertGetId(values: ['name' => 'International Rescue'], id_column: 'id');

        $this->assertSame(10, $id);
    }

    public function testCanInsertIdentityColumn(): void
    {
        DB::identityInsert(table: 'departments', callback: static function (): void {
            DB::query(table: 'departments')->insert(values: [
                'id'   => 100,
                'name' => 'Mountain Rescue',
            ]);
        });

        $count = DB::query(table: 'departments')
            ->whereEqual(column: 'id', value: 100)
            ->count();

        self::assertSame(1, $count);
    }

    public function testCanUpdateRow(): void
    {
        DB::query(table: 'departments')->insert(values: [
            'name' => 'Mountain Rescue',
        ]);

        $count = DB::query(table: 'departments')
            ->whereEqual(column: 'name', value: 'Mountain Rescue')
            ->update(values: [
                'name' => 'Mountain Rescue Updated',
            ]);

        self::assertSame(1, $count);

        $count = DB::query(table: 'departments')
            ->whereEqual(column: 'name', value: 'Mountain Rescue Updated')
            ->count();

        self::assertSame(1, $count);
    }
}
