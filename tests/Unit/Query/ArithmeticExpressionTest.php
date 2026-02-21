<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\ArithmeticExpression;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\Value;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ArithmeticExpression::class)]
class ArithmeticExpressionTest extends AbstractTestCase
{
    public function testCompilesFirebirdMultiplicationAndDivisionResults(): void
    {
        $integer_type = PHP_VERSION_ID < 80400 ? 'INTEGER' : 'BIGINT';

        $expressions = [
            '*' => DB::multiply(DB::column('amount'), DB::value(2)),
            '/' => DB::divide(DB::column('amount'), DB::value(2)),
        ];

        foreach ($expressions as $operator => $expression) {
            $expected = sprintf('("amount" %s CAST(? AS %s))', $operator, $integer_type);

            if (PHP_VERSION_ID < 80400) {
                $expected = sprintf('CAST(%s AS DOUBLE PRECISION)', $expected);
            }

            self::assertSame($expected, $expression->compile(new FirebirdGrammar()));
            self::assertSame([2], $expression->getBindings());
        }
    }

    public function testCompilesNumericOperandsForEachGrammar(): void
    {
        $expression = DB::add(DB::value(2), new Value(1.5));
        $firebird_integer_type = PHP_VERSION_ID < 80400 ? 'INTEGER' : 'BIGINT';

        self::assertSame(
            sprintf('(CAST(? AS %s) + CAST(? AS DOUBLE PRECISION))', $firebird_integer_type),
            $expression->compile(new FirebirdGrammar()),
        );
        self::assertSame(
            '(CAST(? AS BIGINT) + CAST(? AS DOUBLE PRECISION))',
            $expression->compile(new PostgreSqlGrammar()),
        );
        self::assertSame('(CAST(? AS BIGINT) + CAST(? AS FLOAT))', $expression->compile(new SqlServerGrammar()));
        self::assertSame('(? + ?)', $expression->compile(new MySqlGrammar()));
        self::assertSame('(? + ?)', $expression->compile(new MariaDbGrammar()));
        self::assertSame('(? + ?)', $expression->compile(new SqliteGrammar()));
        self::assertSame([2, 1.5], $expression->getBindings());
    }

    public function testRawExpressionsAreNotRewritten(): void
    {
        $expression = DB::add(DB::raw('CAST(? AS INTEGER)', [2]), DB::value('3'));

        self::assertSame('(CAST(? AS INTEGER) + ?)', $expression->compile(new FirebirdGrammar()));
        self::assertSame([2, '3'], $expression->getBindings());
    }

    public function testModulusCompilesForEachGrammar(): void
    {
        $expression = DB::modulus(DB::column('items.amount'), DB::value(3));
        $firebird_integer_type = PHP_VERSION_ID < 80400 ? 'INTEGER' : 'BIGINT';

        self::assertSame(
            sprintf('MOD("pfx_items"."amount", CAST(? AS %s))', $firebird_integer_type),
            $expression->compile(new FirebirdGrammar('pfx_')),
        );
        self::assertSame(
            'MOD("pfx_items"."amount", CAST(? AS BIGINT))',
            $expression->compile(new PostgreSqlGrammar('pfx_')),
        );
        self::assertSame(
            '([pfx_items].[amount] % CAST(? AS BIGINT))',
            $expression->compile(new SqlServerGrammar('pfx_')),
        );
        self::assertSame('MOD(`pfx_items`.`amount`, ?)', $expression->compile(new MySqlGrammar('pfx_')));
        self::assertSame('MOD(`pfx_items`.`amount`, ?)', $expression->compile(new MariaDbGrammar('pfx_')));
        self::assertSame('MOD("pfx_items"."amount", ?)', $expression->compile(new SqliteGrammar('pfx_')));
        self::assertSame([3], $expression->getBindings());
    }

    public function testNestedModulusPreservesAliasesAndBindings(): void
    {
        $expression = DB::modulus(
            DB::add(DB::column('items.amount'), DB::value(5)),
            DB::add(DB::value(2), DB::value(1)),
        );

        self::assertSame(
            'MOD(("items"."amount" + CAST(? AS BIGINT)), (CAST(? AS BIGINT) + CAST(? AS BIGINT)))',
            $expression->compile(new PostgreSqlGrammar('pfx_'), ['items']),
        );
        self::assertSame([5, 2, 1], $expression->getBindings());
    }
}
