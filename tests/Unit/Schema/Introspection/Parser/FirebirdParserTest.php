<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Parser;

use Fisharebest\Database\Schema\Introspection\Parser\FirebirdParser;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(FirebirdParser::class)]
class FirebirdParserTest extends AbstractTestCase
{
    public function testParseDefault(): void
    {
        $parser = new FirebirdParser();

        self::assertNull($parser->parseDefault(default: 'DEFAULT null'));
        self::assertNull($parser->parseDefault(default: 'DEFAULT NULL'));
        self::assertSame(123, $parser->parseDefault(default: 'DEFAULT 123'));
        self::assertSame(1.23, $parser->parseDefault(default: 'DEFAULT 1.23'));
        self::assertSame('foo', $parser->parseDefault(default: 'DEFAULT \'foo\''));
    }
}
