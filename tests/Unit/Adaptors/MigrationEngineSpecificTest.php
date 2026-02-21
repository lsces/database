<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AbstractAdaptor;
use Fisharebest\Database\Adaptors\MySQLAdaptor;
use Fisharebest\Database\Adaptors\SQLServerAdaptor;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Introspection\Metadata\MigrationState;
use Fisharebest\Database\Schema\Introspection\Parser\Parser;
use Fisharebest\Database\Schema\Introspection\Parser\SQLServerParser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Sql;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use Fisharebest\TestDatabase\AbstractTestCase;

/**
 * Tests for engine-specific migration SQL.
 */
#[CoversClass(MySQLAdaptor::class)]
#[CoversClass(SQLServerAdaptor::class)]
class MigrationEngineSpecificTest extends AbstractTestCase
{
    private function connection(): ConnectionInterface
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
        // Data-aware NOT NULL handling queries row/NULL counts; default to '0' (no conflicting data).
        $connection->method('queryOne')->willReturn('0');

        return $connection;
    }

    public function testMySqlDropForeignKey(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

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
                    DB::integer(name: 'pid'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk1',
                        columns: ['pid'],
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
                    DB::integer(name: 'pid'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE `child` DROP FOREIGN KEY `fk1`',
            $statements[0],
        );
    }

    public function testMySqlDropIndex(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix1', columns: ['name'])],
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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE `users` DROP INDEX `ix1`',
            $statements[0],
        );
    }

    public function testSqlServerDropIndex(): void
    {
        $adaptor = new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $this->connection(),
        );

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix1', columns: ['name'])],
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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertSame(
            'DROP INDEX [ix1] ON [users]',
            $statements[0],
        );
    }

    public function testSqlServerAddColumn(): void
    {
        $adaptor = new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $this->connection(),
        );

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
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        // SQL Server uses ADD (without COLUMN keyword)
        self::assertSame(
            'ALTER TABLE [users] ADD [name] VARCHAR(100)' .
            ' COLLATE Latin1_General_100_BIN2_UTF8',
            $statements[0],
        );
    }

    public function testMySqlAlterColumn(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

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
                    DB::varchar(name: 'name', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // MySQL uses a single MODIFY COLUMN statement.
        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE `users` MODIFY COLUMN `name`' .
            ' VARCHAR(200) COLLATE `utf8mb4_bin` NOT NULL',
            $statements[0],
        );
    }

    public function testMySqlDropPrimaryKey(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        self::assertCount(2, $statements);
        self::assertSame(
            'ALTER TABLE `users` DROP PRIMARY KEY',
            $statements[0],
        );
        self::assertSame(
            'ALTER TABLE `users` ADD PRIMARY KEY (`uuid`)',
            $statements[1],
        );
    }

    public function testSqlServerAlterColumn(): void
    {
        $adaptor = new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $this->connection(),
        );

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
                    DB::varchar(name: 'name', length: 200)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQL Server uses a single ALTER COLUMN with type + nullability.
        self::assertCount(1, $statements);
        self::assertSame(
            'ALTER TABLE [users] ALTER COLUMN [name]' .
            ' VARCHAR(200) COLLATE Latin1_General_100_BIN2_UTF8 NOT NULL',
            $statements[0],
        );
    }

    public function testSqlServerAlterColumnWithDefaultChange(): void
    {
        $adaptor = new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $this->connection(),
        );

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
                    DB::integer(name: 'score')->default(100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQL Server uses ALTER COLUMN + ADD DEFAULT separately.
        self::assertCount(2, $statements);
        self::assertStringContainsString('ALTER COLUMN', $statements[0]);
        self::assertStringContainsString('ADD DEFAULT', $statements[1]);
        self::assertStringContainsString('100', $statements[1]);
    }

    public function testSqlServerAlterColumnSameDefaultNoExtraStatement(): void
    {
        $adaptor = new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $this->connection(),
        );

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->default('foo'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 200)->default('foo'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // Same default — only ALTER COLUMN for type change, no ADD DEFAULT.
        self::assertCount(1, $statements);
        self::assertStringContainsString('ALTER COLUMN', $statements[0]);
        self::assertStringNotContainsString('ADD DEFAULT', $statements[0]);
    }

    public function testBaseAlterExistingColumnsSkipsMissingTargetTableInSource(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

        $state = new MigrationState(
            source: DB::schema(),
            target: DB::schema(tables: [DB::table(name: 'users', columns: [DB::integer(name: 'id')])]),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $method = new ReflectionMethod(AbstractAdaptor::class, 'alterExistingColumns');
        $result = $method->invoke($adaptor, $state);

        self::assertInstanceOf(MigrationState::class, $result);
        self::assertSame([], iterator_to_array($result->sql));
    }

    public function testBaseAlterExistingColumnsSkipsMissingSourceColumn(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

        $state = new MigrationState(
            source: DB::schema(tables: [
                DB::table(name: 'users', columns: [DB::integer(name: 'id')]),
            ]),
            target: DB::schema(tables: [
                DB::table(name: 'users', columns: [DB::integer(name: 'id'), DB::integer(name: 'other_id')]),
            ]),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $method = new ReflectionMethod(AbstractAdaptor::class, 'alterExistingColumns');
        $result = $method->invoke($adaptor, $state);

        self::assertInstanceOf(MigrationState::class, $result);
        self::assertSame([], iterator_to_array($result->sql));
    }

    public function testBaseAlterPrimaryKeysSkipsMissingTargetTableInSource(): void
    {
        $adaptor = new MySQLAdaptor(
            parser: new Parser(),
            connection: $this->connection(),
        );

        $state = new MigrationState(
            source: DB::schema(),
            target: DB::schema(tables: [
                DB::table(
                    name: 'users',
                    columns: [DB::integer(name: 'id')->notNull()],
                    primary_key: DB::primaryKey(columns: ['id']),
                ),
            ]),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $method = new ReflectionMethod(AbstractAdaptor::class, 'alterPrimaryKeys');
        $result = $method->invoke($adaptor, $state);

        self::assertInstanceOf(MigrationState::class, $result);
        self::assertSame([], iterator_to_array($result->sql));
    }
}
