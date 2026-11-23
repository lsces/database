<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AbstractAdaptor;
use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\Adaptors\SQLServerAdaptor;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Introspection\Parser\SQLServerParser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Sql;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

#[CoversClass(AbstractAdaptor::class)]
#[CoversClass(SQLServerAdaptor::class)]
class SQLServerAdaptorTest extends AbstractAdaptorTestCase
{
    public function testIdentifiersAreQuotedCorrectly(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertSame('[foo[\'`"]]bar]', $adaptor->quote(name: 'foo[\'`"]bar'));
    }

    public function testCreateTableSQL(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection(), prefix: '_');
        $sql     = new Sql();

        foreach ($this->schemaWithAllComponents()->getTables() as $table) {
            $sql = $sql->append(sql: $adaptor->createTableSQL(table: $table));
        }

        $expected = [
            'CREATE TABLE [_user] ([id] INTEGER IDENTITY(1,1) NOT NULL, [email] VARCHAR(255) COLLATE Latin1_General_' .
            '100_BIN2_UTF8 NOT NULL, [name] VARCHAR(255) COLLATE Latin1_General_100_BIN2_UTF8 NOT NULL, [aaaaaaaaaaa' .
            'aaaaaaaaaaaaaaaaaaaa] INTEGER, PRIMARY KEY ([id]))',
            'CREATE UNIQUE INDEX [_email_ux1] ON [_user] ([email])',
            'CREATE INDEX [_email_ix1] ON [_user] ([name])',
            'CREATE TABLE [_details] ([id] INTEGER IDENTITY(1,1) NOT NULL, [user_id] INTEGER NOT NULL, [i1] INTEGER,' .
            ' [i2] INTEGER DEFAULT 123, [i3] INTEGER NOT NULL, [i4] INTEGER DEFAULT 123 NOT NULL, [f1] DOUBLE PRECIS' .
            'ION, [f2] DOUBLE PRECISION DEFAULT 1.23, [f3] DOUBLE PRECISION NOT NULL, [f4] DOUBLE PRECISION DEFAULT ' .
            '1.23 NOT NULL, [t1] VARCHAR(MAX) COLLATE Latin1_General_100_BIN2_UTF8, [t2] VARCHAR(MAX) COLLATE Latin1' .
            '_General_100_BIN2_UTF8 NOT NULL, [ts1] DATETIME2(7), [ts2] DATETIME2(7) NOT NULL, [v1] VARCHAR(32) COLL' .
            'ATE Latin1_General_100_BIN2_UTF8, [v2] VARCHAR(32) COLLATE Latin1_General_100_BIN2_UTF8 DEFAULT \'foo\'' .
            ', [v3] VARCHAR(32) COLLATE Latin1_General_100_BIN2_UTF8 NOT NULL, [v4] VARCHAR(32) COLLATE Latin1_Gener' .
            'al_100_BIN2_UTF8 DEFAULT \'foo\' NOT NULL, PRIMARY KEY ([id]))',
            'CREATE INDEX [_ix1] ON [_details] ([i1], [i2], [i3], [i4])',
            'CREATE INDEX [_ix2] ON [_details] ([user_id])',
            'CREATE UNIQUE INDEX [_ux1] ON [_details] ([f1], [f2], [f3], [f4])',
            'ALTER TABLE [_details] ADD CONSTRAINT [_fk1] FOREIGN KEY ([user_id]) REFERENCES [_user] ([id]) ON UPDAT' .
            'E NO ACTION ON DELETE NO ACTION',
        ];

        self::assertSame($expected, iterator_to_array($sql));
    }

    protected function adaptor(ConnectionInterface $connection, string $prefix = ''): AdaptorInterface
    {
        return new SQLServerAdaptor(
            parser: new SQLServerParser(),
            connection: $connection,
            prefix: $prefix,
        );
    }

    public function testIsConcurrencyErrorForSqlServerDeadlock(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Transaction was deadlocked', 0);
        $e->errorInfo = ['40001', 1205, 'Transaction was deadlocked'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '40001');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorForSqlServerLockTimeout(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Lock request time out period exceeded', 0);
        $e->errorInfo = ['HYT00', 1222, 'Lock request time out period exceeded'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, 'HYT00');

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

    public function testMigrateAutoIncrementChangeRebuildsTableWithIdentityInsertAndReseed(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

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
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql        = $adaptor->migrate($source, $target, new MigrationMode(strict_not_null: false));
        $statements = iterator_to_array($sql);

        if (preg_match('/\[(users_[0-9a-f]{16})\]/', $statements[0], $matches) !== 1) {
            self::fail('Expected a temporary table name.');
        }
        $temp = $matches[1];

        self::assertSame([
            'CREATE TABLE [' . $temp . '] ([id] INTEGER NOT NULL)',
            'INSERT INTO [' . $temp . '] ([id]) SELECT [id] FROM [users]',
            'DROP TABLE [users]',
            'CREATE TABLE [users] ([id] INTEGER IDENTITY(1,1) NOT NULL, PRIMARY KEY ([id]))',
            'SET IDENTITY_INSERT [users] ON',
            'INSERT INTO [users] ([id]) SELECT [id] FROM [' . $temp . ']',
            'SET IDENTITY_INSERT [users] OFF',
            "DBCC CHECKIDENT ('users', RESEED)",
            'DROP TABLE [' . $temp . ']',
        ], $statements);
    }
}
