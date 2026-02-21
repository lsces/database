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
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class QueryBuilderMutationTest extends AbstractIntegrationTestCase
{
    use QueryBuilderTestHelpers;

    public function testInsertAndSelectAll(): void
    {
        DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30]);
        DB::query('users')->insert(['name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25]);

        $results = DB::query('users')->select('*')->get();

        self::assertCount(2, $results);
    }

    public function testInsertWithExpression(): void
    {
        DB::query('users')->insert([
            'name'  => DB::raw('UPPER(?)', ['alice']),
            'email' => 'alice@example.com',
            'age'   => 30,
        ]);

        self::assertSame('ALICE', DB::query('users')->value('name'));
    }

    public function testInsertGetIdReturnsSequentialIds(): void
    {
        $id1 = DB::query('users')->insertGetId(
            ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30],
            'id',
        );
        $id2 = DB::query('users')->insertGetId(
            ['name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25],
            'id',
        );

        self::assertSame(1, $id1);
        self::assertSame(2, $id2);
    }

    public function testInsertGetIdWithExpression(): void
    {
        $id = DB::query('users')->insertGetId(
            ['name' => DB::raw('UPPER(?)', ['alice']), 'email' => 'alice@example.com', 'age' => 30],
            'id',
        );

        self::assertSame('ALICE', DB::query('users')->whereEqual('id', $id)->value('name'));
    }

    public function testInsertGetIdWorksWithNullableColumns(): void
    {
        $id = DB::query('users')->insertGetId(
            ['name' => 'Charlie', 'email' => null, 'age' => 40],
            'id',
        );

        self::assertGreaterThan(0, $id);

        $row = DB::query('users')
            ->select('*')
            ->whereEqual('id', $id)
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertNotNull($row);
        self::assertSame('Charlie', self::col($row, 'name'));
        self::assertNull(self::col($row, 'email'));
    }

    public function testInsertBatch(): void
    {
        DB::query('users')->insertBatch([
            ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30],
            ['name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25],
            ['name' => 'Charlie', 'email' => 'charlie@example.com', 'age' => 35],
        ]);

        self::assertSame(3, DB::query('users')->count());
    }

    public function testInsertBatchWithExpressions(): void
    {
        DB::query('users')->insertBatch([
            ['name' => DB::raw('UPPER(?)', ['alice']), 'email' => 'alice@example.com', 'age' => 30],
            ['name' => 'Bob', 'email' => DB::raw('LOWER(?)', ['BOB@EXAMPLE.COM']), 'age' => 25],
        ]);

        self::assertSame('ALICE', DB::query('users')->whereEqual('age', 30)->value('name'));
        self::assertSame('bob@example.com', DB::query('users')->whereEqual('age', 25)->value('email'));
    }

    public function testInsertFromSelect(): void
    {
        $this->seedUsers();

        DB::query('settings')->insertFrom(
            ['key', 'value'],
            static fn (QueryBuilder $query) => $query->from('users')
                ->select('name', 'email')
                ->whereGreaterThan('age', 28),
        );

        $rows = DB::query('settings')->select('key', 'value')->orderBy(DB::ascending('key'))->get();

        self::assertCount(2, $rows);
        self::assertSame('Alice', self::col($rows[0], 'key'));
        self::assertSame('alice@example.com', self::col($rows[0], 'value'));
        self::assertSame('Charlie', self::col($rows[1], 'key'));
        self::assertSame('charlie@example.com', self::col($rows[1], 'value'));
    }

    public function testInsertWithNullValues(): void
    {
        $id = DB::query('users')->insertGetId(
            ['name' => 'NullEmail', 'email' => null, 'age' => 20],
            'id',
        );

        $row = DB::query('users')->select('*')->whereEqual('id', $id)->orderBy(DB::ascending('id'))->first();

        self::assertNotNull($row);
        self::assertNull(self::col($row, 'email'));
    }

    public function testUpdateReturnsAffectedRows(): void
    {
        $this->seedUsers();

        $affected = DB::query('users')
            ->whereEqual('name', 'Alice')
            ->update(['age' => 31]);

        self::assertSame(1, $affected);

        $row = DB::query('users')->select('*')
            ->whereEqual('name', 'Alice')
            ->orderBy(DB::ascending('id'))
            ->first();

        self::assertEquals(31, self::col($row, 'age'));
    }

    public function testUpdateMultipleRows(): void
    {
        $this->seedUsers();

        $affected = DB::query('users')
            ->whereGreaterThan('age', 28)
            ->update(['email' => 'updated@example.com']);

        self::assertSame(2, $affected);
    }

    public function testUpdateWithExpression(): void
    {
        $this->seedUsers();

        $age = $this->quoteIdentifier('age');
        $affected = DB::query('users')
            ->whereEqual('name', 'Alice')
            ->update([
                'age' => DB::raw($age . ' + ?', [1]),
                'email' => 'updated@example.com',
            ]);

        self::assertSame(1, $affected);
        self::assertSame(31, (int) DB::query('users')->whereEqual('name', 'Alice')->value('age'));
        self::assertSame('updated@example.com', DB::query('users')->whereEqual('name', 'Alice')->value('email'));
        self::assertSame(25, (int) DB::query('users')->whereEqual('name', 'Bob')->value('age'));
    }

    public function testDeleteReturnsAffectedRows(): void
    {
        $this->seedUsers();

        $affected = DB::query('users')
            ->whereEqual('name', 'Bob')
            ->delete();

        self::assertSame(1, $affected);
        self::assertSame(2, DB::query('users')->count());
    }

    public function testDeleteAllRows(): void
    {
        $this->seedUsers();

        $affected = DB::query('users')->delete();

        self::assertSame(3, $affected);
        self::assertSame(0, DB::query('users')->count());
    }

    public function testInsertOrUpdateInsertsNewRow(): void
    {
        DB::query('settings')->insertOrUpdate(
            ['key' => 'theme'],
            ['value' => 'dark'],
        );

        $row = DB::query('settings')->select('*')
            ->whereEqual('key', 'theme')
            ->orderBy(DB::ascending('key'))
            ->first();

        self::assertNotNull($row);
        self::assertSame('dark', self::col($row, 'value'));
    }

    public function testInsertOrUpdateUpdatesExistingRow(): void
    {
        DB::query('settings')->insert(['key' => 'theme', 'value' => 'light']);

        DB::query('settings')->insertOrUpdate(
            ['key' => 'theme'],
            ['value' => 'dark'],
        );

        self::assertSame(1, DB::query('settings')->count());

        $row = DB::query('settings')->select('*')
            ->whereEqual('key', 'theme')
            ->orderBy(DB::ascending('key'))
            ->first();

        self::assertSame('dark', self::col($row, 'value'));
    }

    public function testInsertOrUpdatePreservesNonConflictColumns(): void
    {
        DB::query('settings')->insert(['key' => 'lang', 'value' => 'en']);

        DB::query('settings')->insertOrUpdate(
            ['key' => 'lang'],
            ['value' => 'fr'],
        );

        $row = DB::query('settings')->select('*')->whereEqual('key', 'lang')->orderBy(DB::ascending('key'))->first();
        self::assertNotNull($row);
        self::assertSame('fr', self::col($row, 'value'));
    }
}
