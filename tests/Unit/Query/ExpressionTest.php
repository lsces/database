<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\RawExpression;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(RawExpression::class)]
class ExpressionTest extends AbstractTestCase
{
    public function testProperties(): void
    {
        $expr = new RawExpression('COUNT(*)', []);

        self::assertSame('COUNT(*)', $expr->sql);
        self::assertSame([], $expr->bindings);
    }

    public function testCompilableInterface(): void
    {
        $expr = new RawExpression('COALESCE(?, ?)', ['a', 'b']);

        self::assertSame('COALESCE(?, ?)', $expr->toSql());
        self::assertSame(['a', 'b'], $expr->getBindings());
    }

    public function testDefaultBindings(): void
    {
        $expr = new RawExpression('NOW()');

        self::assertSame('NOW()', $expr->toSql());
        self::assertSame([], $expr->getBindings());
    }

    public function testCompileReturnsRawSql(): void
    {
        $grammar = new SqliteGrammar();
        $expr = new RawExpression('COUNT(*)');

        self::assertSame('COUNT(*)', $expr->compile($grammar));
    }

    public function testCompileWithComplexExpression(): void
    {
        $grammar = new SqliteGrammar();
        $expr = new RawExpression('COALESCE("name", ?)', ['default']);

        self::assertSame('COALESCE("name", ?)', $expr->compile($grammar));
    }
}
