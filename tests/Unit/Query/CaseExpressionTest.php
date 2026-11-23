<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\CaseValue;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\SearchedCaseExpression;
use Fisharebest\Database\Query\SimpleCaseExpression;
use Fisharebest\TestDatabase\AbstractTestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CaseValue::class)]
#[CoversClass(SearchedCaseExpression::class)]
#[CoversClass(SimpleCaseExpression::class)]
#[CoversClass(DB::class)]
class CaseExpressionTest extends AbstractTestCase
{
    public function testSimpleCaseBindingsAndImmutability(): void
    {
        $base = DB::case(DB::coalesce(DB::column('u.status'), DB::value('unknown')))
            ->when('a', 'active');
        $case = $base->when('b', DB::column('u.name'))->otherwise(null);
        $grammar = DB::connection()->grammar();

        self::assertSame(
            'CASE COALESCE("u"."status", ?) WHEN ? THEN ? WHEN ? THEN "u"."name" ELSE NULL END',
            $case->compile($grammar, ['u']),
        );
        self::assertSame(['unknown', 'a', 'active', 'b'], $case->getBindings());
        self::assertSame(['unknown', 'a', 'active'], $base->getBindings());
    }

    public function testSearchedCaseNestedConditionsAndBindings(): void
    {
        $case = DB::caseWhen(
            static fn ($q) => $q->whereNested(
                static fn (QueryBuilder $q) => $q->whereEqual('u.x', 1)->orWhereNull('u.x'),
            )->whereGreaterThan(DB::length('u.name'), 2),
            'first',
        )->when(static fn ($q) => $q->whereEqual('u.x', 3), DB::column('u.name'))->otherwise('last');

        self::assertSame(
            'CASE WHEN ("u"."x" = ? OR "u"."x" IS NULL) AND LENGTH("u"."name") > ? THEN ?'
            . ' WHEN "u"."x" = ? THEN "u"."name" ELSE ? END',
            $case->compile(DB::connection()->grammar(), ['u']),
        );
        self::assertSame([1, 2, 'first', 3, 'last'], $case->getBindings());
    }

    public function testCaseRejectsMissingWhen(): void
    {
        $this->expectException(LogicException::class);
        self::assertSame('', DB::case('x')->compile(DB::connection()->grammar()));
    }

    public function testCaseRejectsNonPredicateOperations(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::assertSame(
            [],
            DB::caseWhen(static fn ($q) => $q->whereNull('x')->orderBy(DB::ascending('x')), 'x')->getBindings(),
        );
    }

    public function testCaseRejectsEmptyCondition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::assertSame([], DB::caseWhen(static fn ($q) => $q, 'x')->getBindings());
    }

    public function testCaseRejectsSubqueries(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::assertSame(
            [],
            DB::caseWhen(static fn ($q) => $q->whereExists(DB::query('other')->select('id')), 'x')->getBindings(),
        );
    }

    public function testCaseRejectsNonPredicateNestedOperations(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::assertSame(
            [],
            DB::caseWhen(
                static fn ($q) => $q->whereNested(
                    static fn (QueryBuilder $nested) => $nested->whereNull('x')->orderBy(DB::ascending('x')),
                ),
                'x',
            )->getBindings(),
        );
    }

    public function testSubstringCompilesForFirebird(): void
    {
        $substring = DB::substring('name', 1, 2);
        self::assertSame(
            'SUBSTRING("name" FROM CAST(? AS INTEGER) FOR CAST(? AS INTEGER))',
            $substring->compile(new FirebirdGrammar()),
        );
        self::assertSame([1, 2], $substring->getBindings());
    }
}
