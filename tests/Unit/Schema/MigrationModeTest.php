<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\Schema\MigrationMode;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(MigrationMode::class)]
class MigrationModeTest extends AbstractTestCase
{
    public function testDefaultValues(): void
    {
        $mode = new MigrationMode(strict_not_null: false);

        self::assertFalse($mode->strict_not_null);
        self::assertFalse($mode->drop_orphan_columns);
        self::assertFalse($mode->drop_orphan_tables);
    }

    public function testCustomValues(): void
    {
        $mode = new MigrationMode(
            strict_not_null: true,
            drop_orphan_columns: true,
            drop_orphan_tables: true,
        );

        self::assertTrue($mode->strict_not_null);
        self::assertTrue($mode->drop_orphan_columns);
        self::assertTrue($mode->drop_orphan_tables);
    }

    public function testPartialCustomValues(): void
    {
        $mode = new MigrationMode(strict_not_null: false, drop_orphan_columns: true);

        self::assertFalse($mode->strict_not_null);
        self::assertTrue($mode->drop_orphan_columns);
        self::assertFalse($mode->drop_orphan_tables);
    }
}
