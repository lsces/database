<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Sql;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Sql::class)]
class SqlTest extends AbstractTestCase
{
    public function testSql(): void
    {
        $sql = new Sql('foo', 'bar');

        $values = iterator_to_array($sql->getIterator(), false);

        self::assertSame(['foo', 'bar'], $values);
    }

    public function testAppend(): void
    {
        $sql = new Sql('foo', 'bar');
        $sql = $sql->append(sql: new Sql('baz', 'qux'));

        $values = iterator_to_array($sql->getIterator(), false);

        self::assertSame(['foo', 'bar', 'baz', 'qux'], $values);
    }

    public function testPrepend(): void
    {
        $sql = new Sql('foo', 'bar');
        $sql = $sql->prepend(sql: new Sql('baz', 'qux'));

        $values = iterator_to_array($sql->getIterator(), false);

        self::assertSame(['baz', 'qux', 'foo', 'bar'], $values);
    }

    public function testToString(): void
    {
        $sql = new Sql('foo', 'bar');

        self::assertSame('foo;bar', $sql->__toString());
        self::assertSame('foo;bar', (string) $sql);
    }
}
