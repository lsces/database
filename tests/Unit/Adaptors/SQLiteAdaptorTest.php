<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AbstractAdaptor;
use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\Adaptors\SQLiteAdaptor;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\Introspection\Metadata\MigrationState;
use Fisharebest\Database\Schema\Introspection\Parser\Parser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Sql;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(AbstractAdaptor::class)]
#[CoversClass(SQLiteAdaptor::class)]
class SQLiteAdaptorTest extends AbstractAdaptorTestCase
{
    public function testIdentifiersAreQuotedCorrectly(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertSame('"foo[\'`""]bar"', $adaptor->quote(name: 'foo[\'`"]bar'));
    }

    public function testCreateTableSQL(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection(), prefix: '_');
        $sql     = new Sql();

        foreach ($this->schemaWithAllComponents()->getTables() as $table) {
            $sql = $sql->append(sql: $adaptor->createTableSQL(table: $table));
        }

        $expected = [
            'CREATE TABLE "_user" ("id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,' .
            ' "email" VARCHAR(255) NOT NULL, "name" VARCHAR(255) NOT NULL, "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa" INTEGER)',
            'CREATE UNIQUE INDEX "_email_ux1" ON "_user" ("email")',
            'CREATE INDEX "_email_ix1" ON "_user" ("name")',
            'CREATE TABLE "_details" ("id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,' .
            ' "user_id" INTEGER NOT NULL, "i1" INTEGER' .
            ', "i2" INTEGER DEFAULT 123, "i3" INTEGER NOT NULL, "i4" INTEGER DEFAULT 123 NOT NULL, "f1" DOUBLE PRECI' .
            'SION, "f2" DOUBLE PRECISION DEFAULT 1.23, "f3" DOUBLE PRECISION NOT NULL, "f4" DOUBLE PRECISION DEFAULT' .
            ' 1.23 NOT NULL, "t1" TEXT, "t2" TEXT NOT NULL, "ts1" DATETIME, "ts2" DATETIME NOT NULL, "v1" VARCHAR(32' .
            '), "v2" VARCHAR(32) DEFAULT \'foo\', "v3" VARCHAR(32) NOT NULL, "v4" VARCHAR(32) DEFAULT \'foo\' NOT NU' .
            'LL, CONSTRAINT "_fk1" FOREIGN KEY ("user_id") REFERENCES "_user" ("id") ON UPDATE N' .
            'O ACTION ON DELETE NO ACTION)',
            'CREATE INDEX "_ix1" ON "_details" ("i1", "i2", "i3", "i4")',
            'CREATE INDEX "_ix2" ON "_details" ("user_id")',
            'CREATE UNIQUE INDEX "_ux1" ON "_details" ("f1", "f2", "f3", "f4")',
        ];

        self::assertSame($expected, iterator_to_array($sql));
    }

    protected function adaptor(ConnectionInterface $connection, string $prefix = ''): AdaptorInterface
    {
        return new SQLiteAdaptor(
            parser: new Parser(),
            connection: $connection,
            prefix: $prefix,
        );
    }

    public function testCreateTableWithSingleIntegerColumnAsPrimaryKey(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $table = DB::table(
            name: 'counters',
            columns: [
                DB::integer(name: 'id')->autoIncrement()->notNull(),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $sql        = $adaptor->createTableSQL(table: $table);
        $statements = iterator_to_array($sql);

        // Single integer PK should use column-level PRIMARY KEY for rowid alias.
        self::assertCount(1, $statements);
        // Column-level PK format: "id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT
        self::assertStringContainsString('"id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT', $statements[0]);
        // Should NOT have a table-level PRIMARY KEY definition.
        self::assertStringNotContainsString('PRIMARY KEY ("id")', $statements[0]);
    }

    public function testCreateTableWithMultipleColumnsAndIntegerPK(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        // Table with integer PK column plus another integer column.
        // Only the PK column should get column-level PRIMARY KEY.
        $table = DB::table(
            name: 'items',
            columns: [
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                DB::integer(name: 'count')->notNull(),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $sql        = $adaptor->createTableSQL(table: $table);
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        self::assertStringContainsString('"id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT', $statements[0]);
        self::assertSame(1, substr_count($statements[0], 'PRIMARY KEY'));
    }

    public function testCreateTableWithNonIntegerPrimaryKeyUsesTableLevelPK(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $table = DB::table(
            name: 'codes',
            columns: [
                DB::varchar(name: 'code', length: 10)->notNull(),
            ],
            primary_key: DB::primaryKey(columns: ['code']),
        );

        $sql        = $adaptor->createTableSQL(table: $table);
        $statements = iterator_to_array($sql);

        self::assertCount(1, $statements);
        // Should have a table-level PRIMARY KEY since it's not an integer column.
        self::assertStringContainsString('PRIMARY KEY ("code")', $statements[0]);
    }

    public function testIntrospectSchemaFixesForeignKeyNames(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);

        $connection->expects($this->exactly(2))
            ->method('queryColumn')
            ->willReturnOnConsecutiveCalls(
                ['child'], // table names
                ['id'], // primary key columns
            );

        $connection->expects($this->exactly(3))
            ->method('queryAll')
            ->willReturnOnConsecutiveCalls(
                [ // columns
                  [
                      'name'           => 'id',
                      'type'           => 'INTEGER',
                      'not_null'       => 1,
                      'default'        => 'null',
                      'auto_increment' => 0,
                  ],
                  [
                      'name'           => 'parent_id',
                      'type'           => 'INTEGER',
                      'not_null'       => 0,
                      'default'        => 'null',
                      'auto_increment' => 0,
                  ],
                  [
                      'name'           => 'category_id',
                      'type'           => 'INTEGER',
                      'not_null'       => 0,
                      'default'        => 'null',
                      'auto_increment' => 0,
                  ],
                ],
                [], // indexes
                [ // foreign keys (two FKs with synthetic names)
                  [
                      'name'           => 'fk_0',
                      'column'         => 'parent_id',
                      'foreign_table'  => 'parent',
                      'foreign_column' => 'id',
                      'on_update'      => 'no action',
                      'on_delete'      => 'cascade',
                  ],
                  [
                      'name'           => 'fk_1',
                      'column'         => 'category_id',
                      'foreign_table'  => 'category',
                      'foreign_column' => 'id',
                      'on_update'      => 'no action',
                      'on_delete'      => 'no action',
                  ],
                ],
            );

        $sql =
            'CREATE TABLE "child" ("id" INTEGER PRIMARY KEY, "parent_id" INTEGER, "category_id" INTEGER,' .
            ' CONSTRAINT "fk_parent" FOREIGN KEY ("parent_id") REFERENCES "parent" ("id"),' .
            ' CONSTRAINT "fk_category" FOREIGN KEY ("category_id") REFERENCES "category" ("id"))';

        $connection->method('queryOne')
            ->willReturn($sql);

        $adaptor = new SQLiteAdaptor(
            parser: new Parser(),
            connection: $connection,
        );

        $schema = $adaptor->introspectSchema();
        $tables = $schema->getTables();
        self::assertCount(1, $tables);

        $fks = $tables[0]->getForeignKeys();
        self::assertCount(2, $fks);
        // FK names should be extracted from CREATE TABLE SQL, not the synthetic ones.
        self::assertSame('fk_parent', $fks[0]->getName());
        self::assertSame('fk_category', $fks[1]->getName());
    }

    public function testIntrospectSchemaDetectsAutoIncrementWithoutForeignKeys(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);

        $connection->expects($this->exactly(2))
            ->method('queryColumn')
            ->willReturnOnConsecutiveCalls(
                ['simple'], // table names
                ['id'], // primary key columns
            );

        $connection->expects($this->exactly(3))
            ->method('queryAll')
            ->willReturnOnConsecutiveCalls(
                [ // columns
                  ['name' => 'id', 'type' => 'INTEGER', 'not_null' => 1, 'default' => 'null', 'auto_increment' => 0],
                ],
                [], // indexes
                [], // foreign keys (empty)
            );

        $connection->expects($this->once())
            ->method('queryOne')
            ->willReturn('CREATE TABLE "simple" ("id" INTEGER PRIMARY KEY AUTOINCREMENT)');

        $adaptor = new SQLiteAdaptor(
            parser: new Parser(),
            connection: $connection,
        );

        $schema = $adaptor->introspectSchema();
        $tables = $schema->getTables();
        self::assertCount(1, $tables);
        self::assertCount(0, $tables[0]->getForeignKeys());
        $column = $tables[0]->getColumn('id');
        self::assertInstanceOf(IntegerType::class, $column);
        self::assertTrue($column->isAutoIncrement());
    }

    public function testIsConcurrencyErrorForSqliteBusy(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Database is locked', 0);
        $e->errorInfo = ['HY000', 5, 'database is locked'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, 'HY000');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorForSqliteLocked(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Database table is locked', 0);
        $e->errorInfo = ['HY000', 6, 'database table is locked'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, 'HY000');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorReturnsFalseWithNoDriverCode(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Some error', 0);
        $e->errorInfo = ['HY000'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, 'HY000');

        self::assertFalse($adaptor->isConcurrencyError($e));
    }

    public function testMigrateAddNewTable(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = new Schema();
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_name', columns: ['name'])],
                foreign_keys: [],
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite creates table with FKs inline (none here), then indexes separately
        self::assertStringContainsString('CREATE TABLE "users"', $statements[0]);
        self::assertStringContainsString('"id" INTEGER NOT NULL PRIMARY KEY', $statements[0]);
        self::assertSame('CREATE INDEX "ix_name" ON "users" ("name")', $statements[1]);
    }

    public function testMigrateAddNewTableWithForeignKey(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [DB::index(name: 'ix_uid', columns: ['user_id'])],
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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite creates table with FK inline
        self::assertStringContainsString('CONSTRAINT "fk_user" FOREIGN KEY', $statements[0]);
        self::assertStringContainsString('CREATE INDEX "ix_uid"', $statements[1]);
    }

    public function testMigrateAddForeignKeyToExistingTable(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id'),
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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite must recreate the table to add an FK
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
        self::assertStringContainsString('DROP TABLE "posts"', $statements[2]);
        self::assertStringContainsString('CREATE TABLE "posts"', $statements[3]);
        self::assertStringContainsString('CONSTRAINT "fk_user" FOREIGN KEY', $statements[3]);
    }

    public function testMigrateDropForeignKeyFromExistingTable(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id'),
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

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite must recreate the table to drop an FK
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
        self::assertStringContainsString('DROP TABLE "posts"', $statements[2]);
        self::assertStringContainsString('CREATE TABLE "posts"', $statements[3]);
        self::assertStringNotContainsString('FOREIGN KEY', $statements[3]);
    }

    public function testMigrateAlterColumnType(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 200),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite must recreate the table to alter a column
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
        self::assertStringContainsString('DROP TABLE "users"', $statements[2]);
        self::assertStringContainsString('CREATE TABLE "users"', $statements[3]);
        self::assertStringContainsString('VARCHAR(200)', $statements[3]);
    }

    public function testMigrateAlterColumnDefault(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'score')->default(0),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'score')->default(100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite must recreate to change defaults
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
        self::assertStringContainsString('DEFAULT 100', $statements[3]);
    }

    public function testMigrateAlterColumnNullability(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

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

        $sql = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        // SQLite must recreate to change nullability
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
        self::assertStringContainsString('NOT NULL', $statements[3]);
    }

    public function testColumnTypeChangedForSameVarcharLength(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertFalse($adaptor->columnTypeChanged(
            DB::varchar(name: 'a', length: 100),
            DB::varchar(name: 'a', length: 100),
        ));
    }

    public function testColumnTypeChangedForDifferentVarcharLength(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertTrue($adaptor->columnTypeChanged(
            DB::varchar(name: 'a', length: 100),
            DB::varchar(name: 'a', length: 200),
        ));
    }

    public function testColumnTypeChangedForDifferentTypes(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertTrue($adaptor->columnTypeChanged(
            DB::varchar(name: 'a', length: 100),
            DB::text(name: 'a'),
        ));
    }

    public function testColumnTypeChangedForSameIntegerDetectsAutoIncrement(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertTrue($adaptor->columnTypeChanged(
            DB::integer(name: 'a'),
            DB::integer(name: 'a')->autoIncrement(),
        ));
    }

    public function testAlterColumnSQLReturnsEmptyForSQLite(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $table = DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                DB::varchar(name: 'name', length: 100),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $sql = $adaptor->alterColumnSQL(
            table: $table,
            source_column: DB::varchar(name: 'name', length: 100),
            target_column: DB::varchar(name: 'name', length: 200),
        );

        self::assertSame([], iterator_to_array($sql));
    }

    public function testAlterExistingColumnsSkipsMissingTargetTableInSource(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $state = new MigrationState(
            source: DB::schema(),
            target: DB::schema(tables: [DB::table(name: 'users', columns: [DB::integer(name: 'id')])]),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $method = new ReflectionMethod(SQLiteAdaptor::class, 'alterExistingColumns');
        $result = $method->invoke($adaptor, $state);

        self::assertInstanceOf(MigrationState::class, $result);
        self::assertSame([], iterator_to_array($result->sql));
    }

    public function testAlterExistingColumnsSkipsMissingColumnsWhileRecreating(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source_table = DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'id')->notNull(),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $target_table = DB::table(
            name: 'users',
            columns: [
                DB::integer(name: 'other_id'),
                DB::integer(name: 'id')->default(1)->notNull(),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
        );

        $state = new MigrationState(
            source: DB::schema(tables: [$source_table]),
            target: DB::schema(tables: [$target_table]),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $method = new ReflectionMethod(SQLiteAdaptor::class, 'alterExistingColumns');
        $result = $method->invoke($adaptor, $state);

        self::assertInstanceOf(MigrationState::class, $result);
        $statements = iterator_to_array($result->sql);
        self::assertNotEmpty($statements);
        self::assertStringContainsString('CREATE TEMPORARY TABLE', $statements[0]);
    }

    public function testAddNewForeignKeysSkipsMissingTargetTableInSource(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $target = DB::schema(tables: [
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'user_id'),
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

        $state = new MigrationState(
            source: DB::schema(),
            target: $target,
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $result = $adaptor->addNewForeignKeys($state);

        self::assertSame([], iterator_to_array($result->sql));
    }

    public function testDropOldForeignKeysSkipsTablesThatWillBeDropped(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $source = DB::schema(tables: [
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::integer(name: 'user_id'),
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

        $state = new MigrationState(
            source: $source,
            target: DB::schema(),
            mode: new MigrationMode(strict_not_null: false),
            sql: new Sql(),
        );

        $result = $adaptor->dropOldForeignKeys($state);

        self::assertSame([], iterator_to_array($result->sql));
    }
}
