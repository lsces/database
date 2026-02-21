<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Parser;

use Fisharebest\Database\Schema\Introspection\Parser\PostgreSQLParser;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(PostgreSQLParser::class)]
class PostgreSQLParserTest extends AbstractTestCase
{
    public function testParseDefault(): void
    {
        $parser = new PostgreSQLParser();

        self::assertSame('foo', $parser->parseDefault(default: '\'foo\'::character varying'));
    }
}
