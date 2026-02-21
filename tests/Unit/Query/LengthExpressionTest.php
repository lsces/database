<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Query;

use Fisharebest\Database\DB;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\LengthExpression;
use Fisharebest\TestDatabase\AbstractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LengthExpression::class)]
class LengthExpressionTest extends AbstractTestCase
{
    public function testCompilesForEachGrammar(): void
    {
        $expression = DB::length('users.name');

        self::assertSame('CHAR_LENGTH("pfx_users"."name")', $expression->compile(new PostgreSqlGrammar('pfx_')));
        self::assertSame('CHAR_LENGTH("pfx_users"."name")', $expression->compile(new FirebirdGrammar('pfx_')));
        self::assertSame('CHAR_LENGTH(`pfx_users`.`name`)', $expression->compile(new MySqlGrammar('pfx_')));
        self::assertSame('CHAR_LENGTH(`pfx_users`.`name`)', $expression->compile(new MariaDbGrammar('pfx_')));
        self::assertSame('LENGTH("pfx_users"."name")', $expression->compile(new SqliteGrammar('pfx_')));
        self::assertSame(
            "(LEN(CAST([pfx_users].[name] AS NVARCHAR(MAX)) COLLATE Latin1_General_100_CI_AS_SC + N'.') - 1)",
            $expression->compile(new SqlServerGrammar('pfx_')),
        );
        self::assertSame([], $expression->getBindings());
    }

    public function testNestedExpressionAndAliases(): void
    {
        $expression = DB::length(DB::coalesce(DB::column('users.name'), DB::value('fallback')));

        self::assertSame(
            'CHAR_LENGTH(COALESCE("users"."name", ?))',
            $expression->compile(new PostgreSqlGrammar('pfx_'), ['users']),
        );
        self::assertSame(['fallback'], $expression->getBindings());
    }
}
