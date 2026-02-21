<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Metadata;

use Fisharebest\Database\Schema\Introspection\Metadata\ForeignKeyData;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ForeignKeyData::class)]
class ForeignKeyDataTest extends AbstractTestCase
{
    public function testForeignKeyData(): void
    {
        $result = new ForeignKeyData(row: [
            'name'           => null,
            'column'         => null,
            'foreign_table'  => null,
            'foreign_column' => null,
            'on_update'      => 'cascade',
            'on_delete'      => 'set null',
        ]);

        self::assertSame('', $result->name);
        self::assertSame('', $result->column);
        self::assertSame('', $result->foreign_table);
        self::assertSame('', $result->foreign_column);
        self::assertSame('CASCADE', $result->on_update);
        self::assertSame('SET NULL', $result->on_delete);
    }
}
