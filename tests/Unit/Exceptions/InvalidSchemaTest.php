<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Exceptions;

use Fisharebest\Database\Exceptions\InvalidSchema;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(InvalidSchema::class)]
class InvalidSchemaTest extends AbstractTestCase
{
    public function testExtendsLogicException(): void
    {
        $e = new InvalidSchema('bad schema');

        self::assertInstanceOf(LogicException::class, $e);
        self::assertSame('bad schema', $e->getMessage());
    }
}
