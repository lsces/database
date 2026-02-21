<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AbstractAdaptor;
use Fisharebest\Database\Adaptors\PostgreSQLAdaptor;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Introspection\Parser\PostgreSQLParser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

/**
 * Tests for schema migration SQL generation.
 * Uses PostgreSQL adaptor as the reference implementation (ANSI-standard SQL).
 */
#[CoversClass(AbstractAdaptor::class)]
#[CoversClass(PostgreSQLAdaptor::class)]
class MigrationTest extends AbstractTestCase
{
    private function adaptor(string $count = '0'): PostgreSQLAdaptor
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('quote')
            ->willReturnCallback(
                static fn (string|int|float|null $s): string => match (true) {
                    $s === null              => 'NULL',
                    is_int($s), is_float($s) => (string) $s,
                    default                  => "'" . str_replace("'", "''", $s) . "'",
                }
            );
        // Data-aware NOT NULL handling queries row/NULL counts.  Default to '0' (empty table,
        // no NULLs) so that constraints converge; pass a non-zero count to simulate conflicting data.
        $connection->method('queryOne')->willReturn($count);

        return new PostgreSQLAdaptor(
            parser: new PostgreSQLParser(),
            connection: $connection,
        );
    }

    public function testNoChanges(): void
    {
        $schema = new Schema();
        $sql = $this->adaptor()->migrate($schema, $schema, new MigrationMode(strict_not_null: false));

        self::assertSame('', (string) $sql);
    }

    public function testAddNewTable(): void
    {
        $source = new Schema();
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('CREATE TABLE', $statements[0]);
        self::assertStringContainsString('"users"', $statements[0]);
    }

    public function testDropOldTable(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'old_table',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);
        $target = new Schema();

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false, drop_orphan_tables: true),
        );
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame('DROP TABLE "old_table"', $statements[0]);
    }

    public function testKeepOrphanTable(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'old_table',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);
        $target = new Schema();

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(0, $statements);
    }

    public function testAddNewColumn(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'email', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ADD COLUMN "email" VARCHAR(200) COLLATE "und-x-icu"',
            $statements[0],
        );
    }

    public function testDropOrphanColumnWhenModeIsDropOrphanColumns(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'legacy', length: 50),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false, drop_orphan_columns: true),
        );
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" DROP COLUMN "legacy"',
            $statements[0],
        );
    }

    public function testKeepOrphanColumnWhenModeIsKeepOrphanColumns(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'legacy', length: 50),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false),
        );
        $statements = iterator_to_array($sql);

        self::assertCount(0, $statements);
    }

    public function testDropOldIndex(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_name', columns: ['name'])],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame('DROP INDEX "ix_name"', $statements[0]);
    }

    public function testAddNewIndex(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_name', columns: ['name'])],
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'CREATE INDEX "ix_name" ON "users" ("name")',
            $statements[0],
        );
    }

    public function testDropOldForeignKey(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "child" DROP CONSTRAINT "fk_parent"',
            $statements[0],
        );
    }

    public function testAddNewForeignKey(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('ADD CONSTRAINT "fk_parent"', $statements[0]);
        self::assertStringContainsString('FOREIGN KEY', $statements[0]);
    }

    public function testNewNotNullColumnIsAddedAsNullableWhenTableHasRows(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'email', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        // Lax mode, table already has rows: the column must be added as nullable,
        // deferring the NOT NULL constraint to a later run.
        $sql = $this->adaptor('1')->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('ADD COLUMN', $statements[0]);
        self::assertStringNotContainsString('NOT NULL', $statements[0]);
    }

    public function testNewNotNullColumnKeepsNotNullWhenTableIsEmpty(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'email', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        // Lax mode, but the table is empty ('0' rows), so the NOT NULL constraint
        // converges in a single run.
        $sql = $this->adaptor('0')->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('ADD COLUMN', $statements[0]);
        self::assertStringContainsString('NOT NULL', $statements[0]);
    }

    public function testNewNotNullColumnKeepsNotNullInStrictMode(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'email', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        // Strict mode always emits NOT NULL, even when the table has rows.
        $sql = $this->adaptor('1')->migrate($source, $target, new MigrationMode(strict_not_null: true));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('ADD COLUMN', $statements[0]);
        self::assertStringContainsString('NOT NULL', $statements[0]);
    }

    public function testNewNotNullColumnWithDefaultKeepsNotNull(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'status', length: 50)->default('active')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // Has a default, so NOT NULL is safe for existing rows.
        self::assertCount(1, $statements);
        self::assertStringContainsString('ADD COLUMN', $statements[0]);
        self::assertStringContainsString('NOT NULL', $statements[0]);
    }

    public function testModifiedIndexIsDroppedAndRecreated(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                    DB::varchar(name: 'email', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_name', columns: ['name'])],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                    DB::varchar(name: 'email', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_name', columns: ['name', 'email']),
                ],
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(2, $statements);
        self::assertSame('DROP INDEX "ix_name"', $statements[0]);
        self::assertSame(
            'CREATE INDEX "ix_name" ON "users" ("name", "email")',
            $statements[1],
        );
    }

    public function testComplexMigration(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'obsolete',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                    DB::varchar(name: 'legacy_col', length: 50),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_old', columns: ['name'])],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                    DB::varchar(name: 'email', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_email', columns: ['email']),
                ],
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'user_id'),
                    DB::text(name: 'body'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_user',
                        columns: ['user_id'],
                        foreign_table: 'users',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false, drop_orphan_columns: true, drop_orphan_tables: true),
        );
        $statements = iterator_to_array($sql);

        // Should contain: drop old index, drop old table, create new table,
        // add new column, drop orphan column, add new index, add FK.
        self::assertNotEmpty($statements);

        $joined = implode('; ', $statements);
        self::assertStringContainsString('DROP INDEX "ix_old"', $joined);
        self::assertStringContainsString('DROP TABLE "obsolete"', $joined);
        self::assertStringContainsString('CREATE TABLE "posts"', $joined);
        self::assertStringContainsString('ADD COLUMN "email"', $joined);
        self::assertStringContainsString('DROP COLUMN "legacy_col"', $joined);
        self::assertStringContainsString('CREATE INDEX "ix_email"', $joined);
        self::assertStringContainsString('FOREIGN KEY', $joined);
    }

    public function testAlterColumnType(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "name" TYPE VARCHAR(200) COLLATE "und-x-icu"',
            $statements[0],
        );
    }

    public function testAlterColumnDefault(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'score'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'score')->default(0),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "score" SET DEFAULT 0',
            $statements[0],
        );
    }

    public function testAlterColumnDropDefault(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'score')->default(0),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'score'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "score" DROP DEFAULT',
            $statements[0],
        );
    }

    public function testAlterColumnNullability(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "name" SET NOT NULL',
            $statements[0],
        );
    }

    public function testAlterColumnNullabilityDeferredWhenColumnHasNulls(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        // Lax mode, the column still contains NULLs ('1'), so the tightening is deferred.
        $sql = $this->adaptor('1')->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(0, $statements);
    }

    public function testAlterColumnNullabilityEnforcedInStrictMode(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        // Strict mode always tightens, regardless of the data.
        $sql = $this->adaptor('1')->migrate($source, $target, new MigrationMode(strict_not_null: true));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "name" SET NOT NULL',
            $statements[0],
        );
    }

    public function testAlterColumnMultipleProperties(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 200)->notNull()->default('unknown'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // Type change + default change + nullability change = 3 statements
        self::assertCount(3, $statements);
        self::assertStringContainsString('TYPE VARCHAR(200)', $statements[0]);
        self::assertStringContainsString("SET DEFAULT 'unknown'", $statements[1]);
        self::assertStringContainsString('SET NOT NULL', $statements[2]);
    }

    public function testAlterPrimaryKey(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'uuid')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'uuid')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['uuid']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(2, $statements);
        self::assertSame(
            'ALTER TABLE "users" DROP CONSTRAINT "users_pkey"',
            $statements[0],
        );
        self::assertSame(
            'ALTER TABLE "users" ADD PRIMARY KEY ("uuid")',
            $statements[1],
        );
    }

    public function testAlterPrimaryKeyUsesIntrospectedConstraintName(): void
    {
        // A source schema obtained by introspection carries the real
        // database-assigned constraint name, which must be used when dropping
        // the primary key (engines such as SQL-Server and Firebird auto-name it
        // unpredictably, so the {table}_pkey guess would fail).
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'uuid')->notNull(),
                ],
                primary_key: new PrimaryKey(columns: ['id'], name: 'PK__users__1A2B3C'),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'uuid')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['uuid']),
            ),
        ]);

        $sql        = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertSame(
            'ALTER TABLE "users" DROP CONSTRAINT "PK__users__1A2B3C"',
            $statements[0],
        );
    }

    public function testNoChangesWhenColumnsAreIdentical(): void
    {
        $schema = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->default('test'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($schema, $schema, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(0, $statements);
    }

    public function testDropForeignKeyBeforeDroppingReferencedTables(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $target = new Schema();

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false, drop_orphan_tables: true),
        );
        $statements = iterator_to_array($sql);

        // The foreign key must be dropped before either table is dropped.  Once it is gone, the
        // two tables can be dropped in any order, so we do not assert a relative order between them.
        $joined = implode('; ', $statements);
        $fk_pos    = strpos($joined, 'DROP CONSTRAINT "fk_parent"');
        $child_pos = strpos($joined, 'DROP TABLE "child"');
        $parent_pos = strpos($joined, 'DROP TABLE "parent"');

        self::assertNotFalse($fk_pos);
        self::assertNotFalse($child_pos);
        self::assertNotFalse($parent_pos);
        self::assertLessThan($child_pos, $fk_pos, 'FK should be dropped before the child table');
        self::assertLessThan($parent_pos, $fk_pos, 'FK should be dropped before the parent table');
    }

    public function testModifiedForeignKeyIsDroppedAndRecreated(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'code')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        // Change FK to point to a different column.
        $target = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'code')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['code'],
                    ),
                ],
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        $joined = implode('; ', $statements);
        self::assertStringContainsString('DROP CONSTRAINT "fk_parent"', $joined);
        self::assertStringContainsString('ADD CONSTRAINT "fk_parent"', $joined);
    }

    public function testDropTableWithForeignKeysDropsForeignKeysFirst(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'child',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'parent_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_parent',
                        columns: ['parent_id'],
                        foreign_table: 'parent',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        // Keep parent, drop child — child has FK that should be dropped first.
        $target = DB::schema(tables: [
            DB::table(
                name: 'parent',
                columns: [DB::integer(name: 'id')->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate(
            $source,
            $target,
            new MigrationMode(strict_not_null: false, drop_orphan_tables: true),
        );
        $statements = iterator_to_array($sql);

        $joined = implode('; ', $statements);
        $fk_pos    = strpos($joined, 'DROP CONSTRAINT "fk_parent"');
        $table_pos = strpos($joined, 'DROP TABLE "child"');

        self::assertNotFalse($fk_pos);
        self::assertNotFalse($table_pos);
        self::assertLessThan($table_pos, $fk_pos, 'FK should be dropped before table');
    }

    public function testAutoIncrementChangeRebuildsTable(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql        = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // Toggling the identity flag cannot be done with ALTER COLUMN, so the table is rebuilt.
        self::assertMatchesRegularExpression('/^CREATE TABLE "items_[0-9a-f]{16}" /', $statements[0]);
        if (preg_match('/"(items_[0-9a-f]{16})"/', $statements[0], $matches) !== 1) {
            self::fail('Expected a temporary table name.');
        }
        $temp = $matches[1];

        self::assertSame([
            'CREATE TABLE "' . $temp . '" ("id" INTEGER NOT NULL)',
            'INSERT INTO "' . $temp . '" ("id") SELECT "id" FROM "items"',
            'DROP TABLE "items"',
            'CREATE TABLE "items" ("id" INTEGER GENERATED BY DEFAULT AS IDENTITY NOT NULL, PRIMARY KEY ("id"))',
            'INSERT INTO "items" ("id") SELECT "id" FROM "' . $temp . '"',
            'SELECT setval(pg_get_serial_sequence(\'"items"\', \'id\'), '
            . 'COALESCE((SELECT MAX("id") FROM "items"), 1), (SELECT MAX("id") FROM "items") IS NOT NULL)',
            'DROP TABLE "' . $temp . '"',
        ], $statements);
    }

    public function testRemovingAutoIncrementRebuildsTableWithoutReseed(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql        = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        if (preg_match('/"(items_[0-9a-f]{16})"/', $statements[0], $matches) !== 1) {
            self::fail('Expected a temporary table name.');
        }
        $temp = $matches[1];

        // The rebuilt table has no identity column, so there is no reseed statement.
        self::assertSame([
            'CREATE TABLE "' . $temp . '" ("id" INTEGER NOT NULL)',
            'INSERT INTO "' . $temp . '" ("id") SELECT "id" FROM "items"',
            'DROP TABLE "items"',
            'CREATE TABLE "items" ("id" INTEGER NOT NULL, PRIMARY KEY ("id"))',
            'INSERT INTO "items" ("id") SELECT "id" FROM "' . $temp . '"',
            'DROP TABLE "' . $temp . '"',
        ], $statements);
    }

    public function testAutoIncrementChangeRebuildDropsAndRestoresInboundForeignKeys(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'lines',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'item_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'lines_fk1',
                        columns: ['item_id'],
                        foreign_table: 'items',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'lines',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'item_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'lines_fk1',
                        columns: ['item_id'],
                        foreign_table: 'items',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $sql        = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);
        $joined     = implode("\n", $statements);

        // The inbound foreign key is dropped before the rebuild and recreated afterwards.
        self::assertStringContainsString('ALTER TABLE "lines" DROP CONSTRAINT "lines_fk1"', $joined);
        self::assertStringContainsString(
            'ALTER TABLE "lines" ADD CONSTRAINT "lines_fk1" FOREIGN KEY ("item_id") REFERENCES "items" ("id")',
            $joined,
        );

        $drop_fk    = array_search('ALTER TABLE "lines" DROP CONSTRAINT "lines_fk1"', $statements, true);
        $drop_table = array_search('DROP TABLE "items"', $statements, true);
        self::assertIsInt($drop_fk);
        self::assertIsInt($drop_table);
        self::assertLessThan($drop_table, $drop_fk);
    }

    public function testAddPrimaryKeyWhereNoneExisted(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "items" ADD PRIMARY KEY ("id")',
            $statements[0],
        );
    }

    public function testDropPrimaryKeyWhenTargetHasNone(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "items" DROP CONSTRAINT "items_pkey"',
            $statements[0],
        );
    }

    public function testTwoTablesPrimaryKeyChangedOnlyInSecond(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'alpha',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'beta',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'code')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'alpha',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'beta',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'code')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['code']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // Only beta's PK should be changed (drop old + add new).
        self::assertCount(2, $statements);
        self::assertStringContainsString('beta', $statements[0]);
        self::assertStringContainsString('beta', $statements[1]);
    }

    public function testNewNotNullColumnWithoutDefaultIsAddedAsNullableInExistingTable(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                    DB::varchar(name: 'email', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // New NOT NULL column in existing table.
        self::assertNotEmpty($statements);
        $joined = implode('; ', $statements);
        self::assertStringContainsString('ADD COLUMN "email"', $joined);
    }

    public function testColumnTypeChangedFromVarcharToInteger(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'code', length: 10),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'items',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'code'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertNotEmpty($statements);
        self::assertStringContainsString('ALTER COLUMN "code" TYPE', $statements[0]);
    }

    public function testAlterColumnDropNotNull(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $this->adaptor()->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE "users" ALTER COLUMN "name" DROP NOT NULL',
            $statements[0],
        );
    }
}
