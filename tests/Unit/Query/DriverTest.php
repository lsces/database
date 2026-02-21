<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Driver;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Driver::class)]
class DriverTest extends AbstractTestCase
{
    public function testValues(): void
    {
        self::assertSame('mysql', Driver::MySQL->value);
        self::assertSame('mariadb', Driver::MariaDB->value);
        self::assertSame('pgsql', Driver::PostgreSQL->value);
        self::assertSame('sqlite', Driver::SQLite->value);
        self::assertSame('sqlsrv', Driver::SqlServer->value);
        self::assertSame('firebird', Driver::Firebird->value);
    }

    public function testFromString(): void
    {
        self::assertSame(Driver::MySQL, Driver::from('mysql'));
        self::assertSame(Driver::MariaDB, Driver::from('mariadb'));
        self::assertSame(Driver::PostgreSQL, Driver::from('pgsql'));
        self::assertSame(Driver::SQLite, Driver::from('sqlite'));
        self::assertSame(Driver::SqlServer, Driver::from('sqlsrv'));
        self::assertSame(Driver::Firebird, Driver::from('firebird'));
    }
}
