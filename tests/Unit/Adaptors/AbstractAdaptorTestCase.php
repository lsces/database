<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Schema\VarcharType;
use Fisharebest\Database\Validator;
use Fisharebest\TestDatabase\AbstractTestCase;
use PDOException;
use ReflectionProperty;
use RuntimeException;

abstract class AbstractAdaptorTestCase extends AbstractTestCase
{
    abstract public function testIdentifiersAreQuotedCorrectly(): void;

    public function testSchemaIntrospectionRespectsPrefix(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('queryColumn')->willReturn(['foo', 'pfx_foo', 'pfxfoo', 'foo_pfx_']);

        $tables = $this->adaptor(connection: $connection, prefix: 'pfx_')->introspectSchema()->getTables();

        self::assertCount(1, $tables);
        self::assertSame('pfx_foo', $tables[0]->getName());
    }

    public function testCannotCreateTableWithAnUnknownColumnType(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Unknown column type: bar');

        $table = DB::table(
            name: 'foo',
            columns: [new UnsupportedType(name: 'bar')],
        );

        $void = $this->adaptor(connection: $this->connection())->createTableSQL(table: $table);
    }

    abstract public function testCreateTableSQL(): void;

    public function testIntrospectSchema(): void
    {
        $adaptor    = $this->adaptor(connection: $this->createStub(ConnectionInterface::class));
        $connection = $this->createMock(ConnectionInterface::class);

        $connection->method('queryColumn')
            ->willReturnCallback(
                static function (string $sql) use ($adaptor): array {
                    if ($sql === $adaptor::TABLES_SQL) {
                        return ['foo'];
                    }

                    if ($sql === $adaptor::PRIMARY_KEY_SQL) {
                        return ['id'];
                    }

                    // PRIMARY_KEY_NAME_SQL, for engines that introspect it.
                    return ['foo_pkey'];
                },
            );

        $queries = [];
        $connection->expects($this->exactly(3))
            ->method('queryAll')
            ->with(
                self::callback(static function (string $sql) use (&$queries): bool {
                    $queries[] = $sql;

                    return true;
                }),
                ['foo'],
            )
            ->willReturnOnConsecutiveCalls(
                [
                    [
                        'name'           => 'id',
                        'type'           => 'INTEGER',
                        'not_null'       => 1,
                        'default'        => 'null',
                        'auto_increment' => 1,
                    ],
                    [
                        'name'           => 'col1',
                        'type'           => 'VARCHAR(32)',
                        'not_null'       => 1,
                        'default'        => 'null',
                        'auto_increment' => 0,
                    ],
                ],
                [
                    ['name' => 'ix1', 'unique' => 0, 'column' => 'col1']],
                [
                    [
                        'name' => 'fk1',
                        'column' => 'col1',
                        'foreign_table' => 'bar',
                        'foreign_column' => 'col1',
                        'on_update' => 'cascade',
                        'on_delete' => 'set null',
                    ]
                ],
            );

        $tables = $this->adaptor(connection: $connection)->introspectSchema()->getTables();

        self::assertSame([$adaptor::COLUMNS_SQL, $adaptor::INDEXES_SQL, $adaptor::FOREIGN_KEYS_SQL], $queries);
        self::assertCount(1, $tables);
        $foo = $tables[0];
        self::assertInstanceOf(Table::class, $foo);

        $primary_key = $foo->getPrimaryKey();
        self::assertInstanceOf(PrimaryKey::class, $primary_key);

        $columns = $foo->getColumns();
        self::assertCount(2, $columns);
        $id = $columns[0];
        self::assertInstanceOf(IntegerType::class, $id);
        $col1 = $columns[1];
        self::assertInstanceOf(VarcharType::class, $col1);

        $indexes = $foo->getIndexes();
        self::assertCount(1, $indexes);
        $ix1 = $indexes[0];
        self::assertInstanceOf(Index::class, $ix1);

        $foreign_keys = $foo->getForeignKeys();
        self::assertCount(1, $indexes);
        $fk1 = $foreign_keys[0];
        self::assertInstanceOf(ForeignKey::class, $fk1);
    }

    protected function schemaWithAllComponents(): Schema
    {
        $user = DB::table(
            name: 'user',
            columns: [
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                DB::varchar(name: 'email', length: 255)->notNull(),
                DB::varchar(name: 'name', length: 255)->notNull(),
                DB::integer(name: str_repeat('a', 31)),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::unique(name: 'email_ux1', columns: ['email']),
                DB::index(name: 'email_ix1', columns: ['name']),
            ],
        );

        $post = DB::table(
            name: 'details',
            columns: [
                // ID fields
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                DB::integer(name: 'user_id')->notNull(),
                // Integers
                DB::integer(name: 'i1'),
                DB::integer(name: 'i2')->default(123),
                DB::integer(name: 'i3')->notNull(),
                DB::integer(name: 'i4')->notNull()->default(123),
                // Floats
                DB::float(name: 'f1'),
                DB::float(name: 'f2')->default(1.23),
                DB::float(name: 'f3')->notNull(),
                DB::float(name: 'f4')->notNull()->default(1.23),
                // Text
                DB::text(name: 't1'),
                DB::text(name: 't2')->notNull(),
                // Timestamp
                DB::datetime(name: 'ts1'),
                DB::datetime(name: 'ts2')->notNull(),
                // Varchar
                DB::varchar(name: 'v1', length: 32),
                DB::varchar(name: 'v2', length: 32)->default('foo'),
                DB::varchar(name: 'v3', length: 32)->notNull(),
                DB::varchar(name: 'v4', length: 32)->notNull()->default('foo'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::index(name: 'ix1', columns: ['i1', 'i2', 'i3', 'i4']),
                DB::index(name: 'ix2', columns: ['user_id']),
                DB::unique(name: 'ux1', columns: ['f1', 'f2', 'f3', 'f4']),
            ],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['user_id'], foreign_table: 'user', foreign_columns: ['id']),
            ],
        );

        $schema = DB::schema(tables: [$user, $post])
            ->withPrefix(prefix: '_')
            ->sortByForeignKeyDependencies();

        $validator = new Validator();
        $validator->validateSchema(schema: $schema);

        return $schema;
    }

    abstract protected function adaptor(ConnectionInterface $connection, string $prefix = ''): AdaptorInterface;

    public function testIsConcurrencyErrorForAnsiSerializationFailure(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Serialization failure', 0);
        $e->errorInfo = ['40001', 0, 'Serialization failure'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '40001');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorForPostgresDeadlock(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Deadlock detected', 0);
        $e->errorInfo = ['40P01', 0, 'Deadlock detected'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '40P01');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorForPostgresLockNotAvailable(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Lock not available', 0);
        $e->errorInfo = ['55P03', 0, 'Lock not available'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '55P03');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsNotConcurrencyErrorForRegularError(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Syntax error', 0);
        $e->errorInfo = ['42000', 0, 'Syntax error'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '42000');

        self::assertFalse($adaptor->isConcurrencyError($e));
    }

    public function testHasTableReturnsTrueWhenTableExists(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('queryColumn')->willReturn(['pfx_users', 'pfx_posts']);

        $adaptor = $this->adaptor(connection: $connection, prefix: 'pfx_');

        self::assertTrue($adaptor->hasTable('users'));
    }

    public function testHasTableReturnsFalseWhenTableDoesNotExist(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('queryColumn')->willReturn(['pfx_users', 'pfx_posts']);

        $adaptor = $this->adaptor(connection: $connection, prefix: 'pfx_');

        self::assertFalse($adaptor->hasTable('missing'));
    }

    public function testHasColumnReturnsTrueWhenColumnExists(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('queryAll')->willReturn([
            ['name' => 'id', 'type' => 'INTEGER', 'not_null' => 1, 'default' => null, 'auto_increment' => 1],
            ['name' => 'email', 'type' => 'VARCHAR(255)', 'not_null' => 1, 'default' => null, 'auto_increment' => 0],
        ]);

        $adaptor = $this->adaptor(connection: $connection);

        self::assertTrue($adaptor->hasColumn('users', 'email'));
    }

    public function testHasColumnReturnsFalseWhenColumnDoesNotExist(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('queryAll')->willReturn([
            ['name' => 'id', 'type' => 'INTEGER', 'not_null' => 1, 'default' => null, 'auto_increment' => 1],
        ]);

        $adaptor = $this->adaptor(connection: $connection);

        self::assertFalse($adaptor->hasColumn('users', 'missing'));
    }

    protected function connection(): ConnectionInterface
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('quote')
            ->willReturnCallback(static fn (string|int|float|null $s): string => match (true) {
                $s === null          => 'NULL',
                is_int($s), is_float($s) => (string) $s,
                default              => "'" . str_replace("'", "''", $s) . "'",
            });
        // Data-aware NOT NULL handling queries row/NULL counts; default to '0' (no conflicting data).
        $connection->method('queryOne')->willReturn('0');

        return $connection;
    }
}
