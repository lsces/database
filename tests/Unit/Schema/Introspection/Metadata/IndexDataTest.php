<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Metadata;

use Fisharebest\Database\Schema\Introspection\Metadata\IndexData;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(IndexData::class)]
class IndexDataTest extends AbstractTestCase
{
    public function testIndexData(): void
    {
        $result = new IndexData(row: [
            'name'   => null,
            'column' => null,
            'unique' => null,
        ]);

        self::assertSame('', $result->name);
        self::assertSame('', $result->column);
        self::assertFalse($result->unique);
    }
}
