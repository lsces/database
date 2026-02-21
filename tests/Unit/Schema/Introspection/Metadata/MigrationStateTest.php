<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema\Introspection\Metadata;

use Fisharebest\Database\Schema\Introspection\Metadata\MigrationState;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Sql;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(MigrationState::class)]
class MigrationStateTest extends AbstractTestCase
{
    public function testMigrationState(): void
    {
        $schema1 = new Schema(tables: []);
        $schema2 = new Schema(tables: []);
        $sql = new Sql();

        $result = new MigrationState(
            source: $schema1,
            target: $schema2,
            mode: new MigrationMode(strict_not_null: false),
            sql: $sql,
        );

        self::assertSame($schema1, $result->source);
        self::assertSame($schema2, $result->target);
        self::assertEquals(new MigrationMode(strict_not_null: false), $result->mode);
        self::assertSame($sql, $result->sql);
    }
}
