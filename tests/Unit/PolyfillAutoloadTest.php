<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Pdo\Firebird;
use Pdo\Mysql;
use Pdo\Pgsql;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SortDirection;

#[CoversNothing]
class PolyfillAutoloadTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPdoClassesAreAutoloadedOnlyWhenNeeded(): void
    {
        $classes = [Sqlite::class, Mysql::class, Pgsql::class, Firebird::class];

        if (PHP_VERSION_ID < 80400) {
            foreach ($classes as $class) {
                self::assertFalse(class_exists($class, false));
                self::assertTrue(class_exists($class));
                self::assertFalse((new ReflectionClass($class))->isFinal());
            }
        } else {
            foreach ($classes as $class) {
                if (class_exists($class)) {
                    self::assertTrue((new ReflectionClass($class))->isInternal());
                }
            }
        }
    }

    public function testSqliteCreateFunction(): void
    {
        $pdo = new Sqlite('sqlite::memory:');

        self::assertTrue($pdo->createFunction('double_value', static fn (int $value): int => $value * 2, 1));
        $statement = $pdo->query('SELECT double_value(21)');
        self::assertNotFalse($statement);
        self::assertSame(42, $statement->fetchColumn());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSortDirectionIsAutoloadedOnlyWhenNeeded(): void
    {
        if (PHP_VERSION_ID < 80600) {
            self::assertFalse(enum_exists(SortDirection::class, false));
        }

        self::assertTrue(enum_exists(SortDirection::class));
        self::assertSame([SortDirection::Ascending, SortDirection::Descending], SortDirection::cases());
        self::assertSame(PHP_VERSION_ID >= 80600, (new ReflectionClass(SortDirection::class))->isInternal());
    }
}
