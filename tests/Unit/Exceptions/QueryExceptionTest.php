<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Exceptions;

use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Exceptions\QueryException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;
use RuntimeException;

#[CoversClass(QueryException::class)]
class QueryExceptionTest extends AbstractTestCase
{
    public function testExtendsDatabaseException(): void
    {
        $previous = new RuntimeException('connection lost');
        $e = new QueryException('SELECT 1', [42], $previous);

        self::assertInstanceOf(DatabaseException::class, $e);
    }

    public function testMessageFromPrevious(): void
    {
        $previous = new RuntimeException('syntax error');
        $e = new QueryException('SELECT ?', ['x'], $previous);

        self::assertSame('syntax error', $e->getMessage());
    }

    public function testCodeIsZero(): void
    {
        $previous = new RuntimeException('fail', 99);
        $e = new QueryException('SELECT 1', [], $previous);

        self::assertSame(0, $e->getCode());
    }

    public function testPreviousException(): void
    {
        $previous = new RuntimeException('fail');
        $e = new QueryException('SELECT 1', [], $previous);

        self::assertSame($previous, $e->getPrevious());
    }

    public function testSqlProperty(): void
    {
        $previous = new RuntimeException('fail');
        $e = new QueryException('INSERT INTO t VALUES (?)', [1], $previous);

        self::assertSame('INSERT INTO t VALUES (?)', $e->sql);
    }

    public function testBindingsProperty(): void
    {
        $previous = new RuntimeException('fail');
        $e = new QueryException('SELECT ?', [42, 'hello'], $previous);

        self::assertSame([42, 'hello'], $e->bindings);
    }
}
