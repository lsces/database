<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\Value;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(Value::class)]
class ValueTest extends AbstractTestCase
{
    public function testStringValue(): void
    {
        $val = new Value('hello');

        self::assertSame('hello', $val->value);
    }

    public function testIntValue(): void
    {
        $val = new Value(42);

        self::assertSame(42, $val->value);
    }

    public function testCompilesAsBoundParameter(): void
    {
        $value = new Value("can't");

        self::assertSame('?', $value->compile(new SqliteGrammar()));
        self::assertSame(["can't"], $value->getBindings());
    }
}
