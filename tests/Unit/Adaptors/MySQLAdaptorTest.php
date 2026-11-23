<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Adaptors;

use Fisharebest\Database\Adaptors\AbstractAdaptor;
use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\Adaptors\MySQLAdaptor;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Introspection\Parser\Parser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Sql;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

#[CoversClass(AbstractAdaptor::class)]
#[CoversClass(MySQLAdaptor::class)]
class MySQLAdaptorTest extends AbstractAdaptorTestCase
{
    public function testIdentifiersAreQuotedCorrectly(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        self::assertSame('`foo[\'``"]bar`', $adaptor->quote(name: 'foo[\'`"]bar'));
    }

    public function testCreateTableSQL(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection(), prefix: '_');
        $sql     = new Sql();

        foreach ($this->schemaWithAllComponents()->getTables() as $table) {
            $sql = $sql->append(sql: $adaptor->createTableSQL(table: $table));
        }

        $expected = [
            'CREATE TABLE `_user` (`id` INTEGER AUTO_INCREMENT NOT NULL, `email` VARCHAR(255) COLLATE `utf8mb4_bin` ' .
            'NOT NULL, `name` VARCHAR(255) COLLATE `utf8mb4_bin` NOT NULL, `aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa` INTEGER' .
            ', PRIMARY KEY (`id`))',
            'CREATE UNIQUE INDEX `_email_ux1` ON `_user` (`email`)',
            'CREATE INDEX `_email_ix1` ON `_user` (`name`)',
            'CREATE TABLE `_details` (`id` INTEGER AUTO_INCREMENT NOT NULL, `user_id` INTEGER NOT NULL, `i1` INTEGER' .
            ', `i2` INTEGER DEFAULT 123, `i3` INTEGER NOT NULL, `i4` INTEGER DEFAULT 123 NOT NULL, `f1` DOUBLE PRECI' .
            'SION, `f2` DOUBLE PRECISION DEFAULT 1.23, `f3` DOUBLE PRECISION NOT NULL, `f4` DOUBLE PRECISION DEFAULT' .
            ' 1.23 NOT NULL, `t1` LONGTEXT COLLATE `utf8mb4_bin`, `t2` LONGTEXT COLLATE `utf8mb4_bin` NOT NULL, `ts1' .
            '` DATETIME(6), `ts2` DATETIME(6) NOT NULL, `v1` VARCHAR(32) COLLATE `utf8mb4_bin`, `v2` VARCHAR(32) COL' .
            'LATE `utf8mb4_bin` DEFAULT \'foo\', `v3` VARCHAR(32) COLLATE `utf8mb4_bin` NOT NULL, `v4` VARCHAR(32) C' .
            'OLLATE `utf8mb4_bin` DEFAULT \'foo\' NOT NULL, PRIMARY KEY (`id`))',
            'CREATE INDEX `_ix1` ON `_details` (`i1`, `i2`, `i3`, `i4`)',
            'CREATE INDEX `_ix2` ON `_details` (`user_id`)',
            'CREATE UNIQUE INDEX `_ux1` ON `_details` (`f1`, `f2`, `f3`, `f4`)',
            'ALTER TABLE `_details` ADD CONSTRAINT `_fk1` FOREIGN KEY (`user_id`) REFERENCES `_user` (`id`) ON UPDAT' .
            'E NO ACTION ON DELETE NO ACTION',
        ];

        self::assertSame($expected, iterator_to_array($sql));
    }

    protected function adaptor(ConnectionInterface $connection, string $prefix = ''): AdaptorInterface
    {
        return new MySQLAdaptor(
            parser: new Parser(),
            connection: $connection,
            prefix: $prefix,
        );
    }

    public function testIsConcurrencyErrorForMysqlDeadlock(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Deadlock found', 0);
        $e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
        $ref = new ReflectionProperty(PDOException::class, 'code');
        $ref->setValue($e, '40001');

        self::assertTrue($adaptor->isConcurrencyError($e));
    }

    public function testIsConcurrencyErrorForMysqlLockWaitTimeout(): void
    {
        $adaptor = $this->adaptor(connection: $this->connection());

        $e = new PDOException('Lock wait timeout exceeded', 0);
        $e->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded'];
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

    public function testMigrateAutoIncrementChangeUsesInPlaceModify(): void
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

        // MySQL's MODIFY COLUMN can add AUTO_INCREMENT in place, so no table rebuild is generated.
        self::assertSame([
            'ALTER TABLE `users` MODIFY COLUMN `id` INTEGER AUTO_INCREMENT NOT NULL',
        ], $statements);
    }
}
