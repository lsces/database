<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Metadata;

use Fisharebest\Database\Schema\Introspection\Metadata\ColumnData;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ColumnData::class)]
class ColumnDataTest extends AbstractTestCase
{
    public function testColumnData(): void
    {
        $result = new ColumnData(row: [
            'name'           => null,
            'type'           => null,
            'default'        => null,
            'not_null'       => null,
            'auto_increment' => null,
        ]);

        self::assertSame('', $result->name);
        self::assertSame('', $result->type);
        self::assertNull($result->default);
        self::assertFalse($result->not_null);
        self::assertFalse($result->auto_increment);
    }
}
