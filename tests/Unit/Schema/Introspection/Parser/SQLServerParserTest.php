<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Parser;

use Fisharebest\Database\Schema\Introspection\Parser\SQLServerParser;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(SQLServerParser::class)]
class SQLServerParserTest extends AbstractTestCase
{
    public function testParseDefault(): void
    {
        $parser = new SQLServerParser();

        // SQLServer often wraps default values in one or more pairs of parentheses.
        self::assertSame(123, $parser->parseDefault(default: '(123)'));
        self::assertSame(123, $parser->parseDefault(default: '((123))'));
        self::assertSame('foo', $parser->parseDefault(default: '(\'foo\')'));
        self::assertSame('foo', $parser->parseDefault(default: '((\'foo\'))'));
        // Mismatched parentheses should not cause an error.
        self::assertSame('123)', $parser->parseDefault(default: '123)'));
        self::assertSame('(123', $parser->parseDefault(default: '(123'));
        self::assertSame('\'foo\')', $parser->parseDefault(default: '\'foo\')'));
        self::assertSame('(\'foo\'', $parser->parseDefault(default: '(\'foo\''));
    }
}
