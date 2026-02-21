<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query\Exception;

use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Driver;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;
use RuntimeException;

#[CoversClass(DatabaseException::class)]
#[CoversClass(QueryException::class)]
#[CoversClass(UnsupportedFeatureException::class)]
class ExceptionTest extends AbstractTestCase
{
    public function testDatabaseExceptionExtendsRuntime(): void
    {
        $e = new DatabaseException('test');

        self::assertInstanceOf(RuntimeException::class, $e);
        self::assertSame('test', $e->getMessage());
    }

    public function testQueryExceptionStoresSqlAndBindings(): void
    {
        $prev = new PDOException('bad SQL');
        $e = new QueryException('SELECT * FROM t WHERE x = ?', ['a'], $prev);

        self::assertInstanceOf(DatabaseException::class, $e);
        self::assertSame('SELECT * FROM t WHERE x = ?', $e->sql);
        self::assertSame(['a'], $e->bindings);
        self::assertSame('bad SQL', $e->getMessage());
        self::assertSame($prev, $e->getPrevious());
    }

    public function testUnsupportedFeatureException(): void
    {
        $e = new UnsupportedFeatureException('REGEX', Driver::SqlServer);

        self::assertInstanceOf(DatabaseException::class, $e);
        self::assertSame('REGEX is not supported on sqlsrv', $e->getMessage());
    }

    public function testUnsupportedFeatureExceptionWithDifferentFeatureAndDriver(): void
    {
        $e = new UnsupportedFeatureException('RETURNING', Driver::Firebird);

        self::assertSame('RETURNING is not supported on firebird', $e->getMessage());
    }
}
