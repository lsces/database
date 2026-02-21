<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\RawExpression;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(FunctionExpression::class)]
class FunctionExpressionTest extends AbstractTestCase
{
    public function testSingleColumnArgument(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('MIN(%s)', ['salary']);

        self::assertSame('MIN("salary")', $expr->compile($grammar));
        self::assertSame([], $expr->getBindings());
    }

    public function testMultipleColumnArguments(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('COALESCE(%s, %s, %s)', ['first_name', 'last_name', 'email']);

        self::assertSame('COALESCE("first_name", "last_name", "email")', $expr->compile($grammar));
    }

    public function testNestedExpressionArguments(): void
    {
        $grammar = new PostgreSqlGrammar();
        $inner   = new FunctionExpression('LOWER(%s)', ['name']);
        $expr    = new FunctionExpression('COALESCE(%s, %s)', [$inner, 'fallback']);

        self::assertSame('COALESCE(LOWER("name"), "fallback")', $expr->compile($grammar));
    }

    public function testRawExpressionArgument(): void
    {
        $grammar = new PostgreSqlGrammar();
        $raw     = new RawExpression('?', ['default']);
        $expr    = new FunctionExpression('COALESCE(%s, %s)', ['name', $raw]);

        self::assertSame('COALESCE("name", ?)', $expr->compile($grammar));
        self::assertSame(['default'], $expr->getBindings());
    }

    public function testTableDotColumnArgument(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('MAX(%s)', ['employees.salary']);

        self::assertSame('MAX("employees"."salary")', $expr->compile($grammar));
    }

    public function testCountStar(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('COUNT(%s)', ['*']);

        self::assertSame('COUNT(*)', $expr->compile($grammar));
    }

    public function testCountDistinct(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('COUNT(DISTINCT %s)', ['email']);

        self::assertSame('COUNT(DISTINCT "email")', $expr->compile($grammar));
    }

    public function testLiteralPercentInTemplateIsPreserved(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression("DATE_FORMAT(%s, '%Y-%m-%d')", ['created_at']);

        self::assertSame('DATE_FORMAT("created_at", \'%Y-%m-%d\')', $expr->compile($grammar));
        self::assertSame([], $expr->getBindings());
    }

    public function testTemplateWithoutPlaceholders(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = new FunctionExpression('CURRENT_TIMESTAMP', []);

        self::assertSame('CURRENT_TIMESTAMP', $expr->compile($grammar));
    }
}
