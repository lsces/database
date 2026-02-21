<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\CompiledQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(CompiledQuery::class)]
class CompiledQueryTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $query = new CompiledQuery('SELECT * FROM users WHERE id = ?', [42]);

        self::assertSame('SELECT * FROM users WHERE id = ?', $query->sql);
        self::assertSame([42], $query->bindings);
    }

    public function testDefaultBindings(): void
    {
        $query = new CompiledQuery('SELECT 1');

        self::assertSame('SELECT 1', $query->sql);
        self::assertSame([], $query->bindings);
    }
}
