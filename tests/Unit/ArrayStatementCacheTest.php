<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\ArrayStatementCache;
use InvalidArgumentException;
use PDO;
use Pdo\Sqlite;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArrayStatementCache::class)]
class ArrayStatementCacheTest extends TestCase
{
    public function testCapacityMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ArrayStatementCache(0);
    }

    public function testDoesNotReplaceAnIdleStatement(): void
    {
        $pdo = new Sqlite('sqlite::memory:');
        $first = $pdo->prepare('SELECT 1');
        $second = $pdo->prepare('SELECT 1');
        self::assertInstanceOf(PDOStatement::class, $first);
        self::assertInstanceOf(PDOStatement::class, $second);

        $cache = new ArrayStatementCache();
        $cache->put('SELECT 1', $first);
        $cache->put('SELECT 1', $second);

        self::assertSame($first, $cache->take('SELECT 1'));
    }

    public function testEvictsLeastRecentlyReturnedStatement(): void
    {
        $pdo = new Sqlite('sqlite::memory:');
        $first = $pdo->prepare('SELECT 1');
        $second = $pdo->prepare('SELECT 2');
        $third = $pdo->prepare('SELECT 3');
        self::assertInstanceOf(PDOStatement::class, $first);
        self::assertInstanceOf(PDOStatement::class, $second);
        self::assertInstanceOf(PDOStatement::class, $third);

        $cache = new ArrayStatementCache(2);
        $cache->put('SELECT 1', $first);
        $cache->put('SELECT 2', $second);
        self::assertSame($first, $cache->take('SELECT 1'));
        $cache->put('SELECT 1', $first);
        $cache->put('SELECT 3', $third);

        self::assertNull($cache->take('SELECT 2'));
        self::assertSame($first, $cache->take('SELECT 1'));
        self::assertSame($third, $cache->take('SELECT 3'));
    }

    public function testTakeRemovesStatement(): void
    {
        $pdo = new Sqlite('sqlite::memory:');
        $statement = $pdo->prepare('SELECT 1');
        self::assertInstanceOf(PDOStatement::class, $statement);

        $cache = new ArrayStatementCache();
        $cache->put('SELECT 1', $statement);

        self::assertSame($statement, $cache->take('SELECT 1'));
        self::assertNull($cache->take('SELECT 1'));
    }
}
