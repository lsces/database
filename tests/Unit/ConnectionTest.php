<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Adaptors\FirebirdAdaptor;
use Fisharebest\Database\Adaptors\MySQLAdaptor;
use Fisharebest\Database\Adaptors\PostgreSQLAdaptor;
use Fisharebest\Database\Adaptors\SQLiteAdaptor;
use Fisharebest\Database\Adaptors\SQLServerAdaptor;
use Fisharebest\Database\ArrayStatementCache;
use Fisharebest\Database\Connection;
use Fisharebest\Database\DB;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\StatementCacheInterface;
use Fisharebest\Database\StatementLoggerInterface;
use PDO;
use Pdo\Sqlite;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;
use ReflectionProperty;
use RuntimeException;
use ValueError;

use function class_exists;

#[CoversClass(Connection::class)]
class ConnectionTest extends AbstractTestCase
{
    private Connection $connection;

    /**
     * @return int|float|string|null
     */
    private static function col(object $row, string $column): int|float|string|null
    {
        $values = (array) $row;

        $value = $values[$column] ?? null;

        if ($value === null || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return null;
    }

    private static function countingPdo(): CountingSqlitePDO
    {
        return new CountingSqlitePDO('sqlite::memory:');
    }

    protected function schema(): Schema
    {
        return DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 255),
                    DB::varchar(name: 'email', length: 255),
                    DB::integer(name: 'active')->default(1),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->connection = DB::connection();
    }

    // ─── Constructor ─────────────────────────────────────────────────

    public function testConstructorWithSQLiteDriver(): void
    {
        $pdo = $this->createMock(Sqlite::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'sqlite'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(2))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([[PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION], [PDO::ATTR_STRINGIFY_FETCHES, false]], $calls);
        self::assertInstanceOf(SQLiteAdaptor::class, $connection->adaptor());
    }

    public function testConstructorWithMySQLDriver(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'mysql'],
            [PDO::ATTR_SERVER_VERSION, '8.0.30'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(3))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([
            [PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION],
            [PDO::ATTR_STRINGIFY_FETCHES, false],
            [PDO::ATTR_EMULATE_PREPARES, false],
        ], $calls);
        self::assertInstanceOf(MySQLAdaptor::class, $connection->adaptor());
    }

    public function testConstructorWithMariaDBDriver(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'mysql'],
            [PDO::ATTR_SERVER_VERSION, '5.5.5-10.6.12-MariaDB'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(3))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([
            [PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION],
            [PDO::ATTR_STRINGIFY_FETCHES, false],
            [PDO::ATTR_EMULATE_PREPARES, false],
        ], $calls);
        self::assertInstanceOf(MySQLAdaptor::class, $connection->adaptor());
    }

    public function testConstructorWithPostgreSQLDriver(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'pgsql'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(2))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([[PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION], [PDO::ATTR_STRINGIFY_FETCHES, false]], $calls);
        self::assertInstanceOf(PostgreSQLAdaptor::class, $connection->adaptor());
    }

    public function testConstructorWithSqlServerDriver(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'sqlsrv'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(3))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([
            [PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION],
            [PDO::ATTR_STRINGIFY_FETCHES, false],
            [PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE, true],
        ], $calls);
        self::assertInstanceOf(SQLServerAdaptor::class, $connection->adaptor());
    }

    public function testConstructorWithFirebirdDriver(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'firebird'],
        ]);

        $calls = [];
        $pdo->expects($this->exactly(2))->method('setAttribute')->willReturnCallback(
            function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = [$attribute, $value];

                return true;
            }
        );

        $connection = new Connection($pdo);

        self::assertSame([[PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION], [PDO::ATTR_STRINGIFY_FETCHES, false]], $calls);
        self::assertInstanceOf(FirebirdAdaptor::class, $connection->adaptor());
        self::assertNull($connection->statementCache());

        $connection->setStatementCache(new ArrayStatementCache());
        self::assertNull($connection->statementCache());

        $connection->setStatementCache(null);
        self::assertNull($connection->statementCache());
    }

    public function testConstructorWithUnknownDriverThrowsException(): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'unknown'],
        ]);

        $this->expectException(ValueError::class);

        new Connection($pdo);
    }

    // ─── exec() ──────────────────────────────────────────────────────

    public function testExec(): void
    {
        $result = $this->connection->exec('CREATE TABLE pfx_test (id INTEGER)');

        self::assertSame(0, $result);
    }

    public function testInsert(): void
    {
        $this->connection->insert(
            'INSERT INTO pfx_users (name, email) VALUES (?, ?)',
            ['John', 'john@example.com'],
        );

        $results = $this->connection->select('SELECT name FROM pfx_users');
        self::assertCount(1, $results);
    }

    public function testLastInsertIdWithNoPreviousInsertThrowsException(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageExact('Failed to retrieve last insert ID');

        $this->connection->lastInsertId();
    }

    public function testLastInsertId(): void
    {
        $this->connection->insert(
            'INSERT INTO pfx_users (name, email) VALUES (?, ?)',
            ['John', 'john@example.com'],
        );
        $id = $this->connection->lastInsertId();

        self::assertSame(1, $id);

        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Jane', 'jane@example.com']);
        $id = $this->connection->lastInsertId();

        self::assertSame(2, $id);
    }

    public function testSelect(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Jane', 'jane@example.com']);

        $results = $this->connection->select('SELECT name, email FROM pfx_users ORDER BY name');

        self::assertCount(2, $results);
        self::assertSame('Jane', self::col($results[0], 'name'));
        self::assertSame('jane@example.com', self::col($results[0], 'email'));
        self::assertSame('John', self::col($results[1], 'name'));
    }

    public function testSelectWithBindings(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Jane', 'jane@example.com']);

        $results = $this->connection->select('SELECT name FROM pfx_users WHERE name = ?', ['Jane']);

        self::assertCount(1, $results);
        self::assertSame('Jane', self::col($results[0], 'name'));
    }

    public function testSelectRow(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);

        $result = $this->connection->selectRow('SELECT name FROM pfx_users WHERE id = ?', [1]);

        self::assertNotNull($result);
        self::assertSame('John', self::col($result, 'name'));
    }

    public function testSelectRowReturnsNullWhenNotFound(): void
    {
        $result = $this->connection->selectRow('SELECT name FROM pfx_users WHERE id = ?', [999]);

        self::assertNull($result);
    }

    public function testSelectOne(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);

        $result = $this->connection->selectOne('SELECT name FROM pfx_users WHERE id = ?', [1]);

        self::assertSame('John', $result);
    }

    public function testSelectOneReturnsNullWhenNotFound(): void
    {
        $result = $this->connection->selectOne('SELECT name FROM pfx_users WHERE id = ?', [999]);

        self::assertNull($result);
    }

    public function testSelectCursor(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Jane', 'jane@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Bob', 'bob@example.com']);

        $names = [];
        foreach ($this->connection->selectCursor('SELECT name FROM pfx_users ORDER BY name') as $row) {
            $names[] = self::col($row, 'name');
        }

        self::assertSame(['Bob', 'Jane', 'John'], $names);
    }

    public function testSelectCursorCanBreakEarly(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['A', 'a@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['B', 'b@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['C', 'c@example.com']);

        $names = [];
        foreach ($this->connection->selectCursor('SELECT name FROM pfx_users ORDER BY name') as $row) {
            $names[] = self::col($row, 'name');
            if (count($names) === 2) {
                break;
            }
        }

        self::assertSame(['A', 'B'], $names);
    }

    public function testStatementCacheCanBeInjected(): void
    {
        $cache = $this->createMock(StatementCacheInterface::class);
        $cache->expects($this->once())->method('take')->with('SELECT ?')->willReturn(null);
        $cache->expects($this->once())->method('put')->with('SELECT ?', self::isInstanceOf(PDOStatement::class));

        $pdo = class_exists(Sqlite::class) ? new Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $connection = new Connection($pdo);
        $connection->setStatementCache($cache);

        self::assertSame($cache, $connection->statementCache());
        self::assertSame('value', $connection->selectOne('SELECT ?', ['value']));
    }

    public function testStatementCacheDoesNotStoreUnclosedCursor(): void
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('fetchColumn')->willReturn('value');
        $statement->method('closeCursor')->willReturn(false);

        $cache = $this->createMock(StatementCacheInterface::class);
        $cache->method('take')->willReturn($statement);
        $cache->expects($this->never())->method('put');

        $pdo = class_exists(Sqlite::class) ? new Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $connection = new Connection($pdo);
        $connection->setStatementCache($cache);

        $this->expectException(QueryException::class);
        $connection->queryOne('SELECT 1');
    }

    public function testStatementCacheReusesBindingsAndStatements(): void
    {
        $pdo = self::countingPdo();
        $connection = new Connection($pdo);

        self::assertSame('first', $connection->selectOne('SELECT ?', ['first']));
        self::assertSame('second', $connection->selectOne('SELECT ?', ['second']));
        self::assertSame(1, $pdo->prepares);
    }

    public function testStatementCacheCanBeDisabledAndRestored(): void
    {
        $pdo        = self::countingPdo();
        $connection = new Connection($pdo);
        $cache      = $connection->statementCache();
        self::assertNotNull($cache);

        self::assertSame('first', $connection->selectOne('SELECT ?', ['first']));
        $connection->setStatementCache(null);
        self::assertNull($connection->statementCache());
        self::assertSame('second', $connection->selectOne('SELECT ?', ['second']));
        self::assertSame('third', $connection->selectOne('SELECT ?', ['third']));
        $connection->setStatementCache($cache);
        self::assertSame('fourth', $connection->selectOne('SELECT ?', ['fourth']));
        self::assertSame(3, $pdo->prepares);
    }

    public function testCursorReturnsStatementToOriginalCacheAfterSwitch(): void
    {
        $pdo        = self::countingPdo();
        $connection = new Connection($pdo);
        $old_cache  = $connection->statementCache();
        self::assertNotNull($old_cache);
        $new_cache = new ArrayStatementCache();
        $sql       = 'SELECT 1 AS value UNION ALL SELECT 2 AS value';

        $cursor = $connection->selectCursor($sql);
        self::assertSame(1, $cursor->current()->value);
        $connection->setStatementCache($new_cache);
        unset($cursor);

        self::assertNull($new_cache->take($sql));
        self::assertInstanceOf(PDOStatement::class, $old_cache->take($sql));
    }

    public function testCursorStartedWithoutCacheDoesNotPopulateNewCache(): void
    {
        $pdo        = self::countingPdo();
        $connection = new Connection($pdo);
        $connection->setStatementCache(null);
        $sql = 'SELECT 1 AS value UNION ALL SELECT 2 AS value';

        $cursor = $connection->selectCursor($sql);
        self::assertSame(1, $cursor->current()->value);
        $connection->setStatementCache(new ArrayStatementCache());
        unset($cursor);

        self::assertSame(1, $connection->selectOne($sql));
        self::assertSame(2, $pdo->prepares);
    }

    public function testStatementLoggerRecordsSuccessfulQueriesAndExec(): void
    {
        $connection = new Connection(self::countingPdo());
        $events     = [];
        $logger     = $this->createMock(StatementLoggerInterface::class);
        $logger->expects($this->exactly(2))->method('log')
            ->willReturnCallback(static function (
                string $sql,
                array $bindings,
                float $duration,
                QueryException|null $error,
            ) use (&$events): void {
                $events[] = [$sql, $bindings, $duration, $error];
            });
        $connection->setStatementLogger($logger);
        self::assertSame($logger, $connection->statementLogger());

        self::assertSame('secret', $connection->selectOne('SELECT ?', ['secret']));
        self::assertSame(0, $connection->exec('CREATE TABLE logger_test (id INTEGER)'));
        self::assertSame('SELECT ?', $events[0][0]);
        self::assertSame(['secret'], $events[0][1]);
        self::assertGreaterThanOrEqual(0.0, $events[0][2]);
        self::assertNull($events[0][3]);
        self::assertSame('CREATE TABLE logger_test (id INTEGER)', $events[1][0]);
        self::assertSame([], $events[1][1]);
        self::assertGreaterThanOrEqual(0.0, $events[1][2]);
        self::assertNull($events[1][3]);
        $connection->setStatementLogger(null);
        self::assertNull($connection->statementLogger());
        self::assertSame(1, $connection->selectOne('SELECT 1'));
    }

    public function testStatementLoggerRecordsFailures(): void
    {
        $connection = new Connection(self::countingPdo());
        $events     = [];
        $logger     = $this->createMock(StatementLoggerInterface::class);
        $logger->expects($this->exactly(2))->method('log')
            ->willReturnCallback(static function (
                string $sql,
                array $bindings,
                float $duration,
                QueryException|null $error,
            ) use (&$events): void {
                $events[] = [$sql, $bindings, $duration, $error];
            });
        $connection->setStatementLogger($logger);

        foreach (
            [
                ['SELECT * FROM missing_table WHERE id = ?', [5]],
                ['DELETE FROM missing_table', []],
            ] as [$sql, $bindings]
        ) {
            try {
                if ($bindings === []) {
                    $connection->exec($sql);
                } else {
                    $connection->selectOne($sql, $bindings);
                }
                self::fail('Expected QueryException');
            } catch (QueryException $error) {
                self::assertSame($error, $events[count($events) - 1][3]);
            }
        }

        self::assertSame('SELECT * FROM missing_table WHERE id = ?', $events[0][0]);
        self::assertSame([5], $events[0][1]);
        self::assertGreaterThanOrEqual(0.0, $events[0][2]);
        self::assertSame('DELETE FROM missing_table', $events[1][0]);
        self::assertSame([], $events[1][1]);
        self::assertGreaterThanOrEqual(0.0, $events[1][2]);
    }

    public function testStatementLoggerDurationIncludesPreparationAndExec(): void
    {
        if (class_exists(Sqlite::class)) {
            $pdo = new class ('sqlite::memory:') extends Sqlite {
                /** @param array<int, mixed> $options */
                public function prepare(string $query, array $options = []): PDOStatement|false
                {
                    usleep(20_000);

                    return parent::prepare($query, $options);
                }

                public function exec(string $statement): int|false
                {
                    usleep(20_000);

                    return parent::exec($statement);
                }
            };
        } else {
            $pdo = new class ('sqlite::memory:') extends PDO {
                /** @param array<int, mixed> $options */
                public function prepare(string $query, array $options = []): PDOStatement|false
                {
                    usleep(20_000);

                    return parent::prepare($query, $options);
                }

                public function exec(string $statement): int|false
                {
                    usleep(20_000);

                    return parent::exec($statement);
                }
            };
        }
        $connection = new Connection($pdo);
        $durations  = [];
        $logger     = $this->createMock(StatementLoggerInterface::class);
        $logger->expects($this->exactly(4))->method('log')
            ->willReturnCallback(static function (
                string $sql,
                array $bindings,
                float $duration,
                QueryException|null $error,
            ) use (&$durations): void {
                $durations[] = $duration;
            });
        $connection->setStatementLogger($logger);

        self::assertSame(1, $connection->selectOne('SELECT 1'));
        self::assertSame(0, $connection->exec('CREATE TABLE timing_test (id INTEGER)'));
        try {
            $connection->selectOne('SELECT * FROM missing_table');
            self::fail('Expected QueryException');
        } catch (QueryException) {
        }
        try {
            $connection->exec('DELETE FROM missing_table');
            self::fail('Expected QueryException');
        } catch (QueryException) {
        }
        self::assertGreaterThanOrEqual(0.02, $durations[0]);
        self::assertGreaterThanOrEqual(0.02, $durations[1]);
        self::assertGreaterThanOrEqual(0.02, $durations[2]);
        self::assertGreaterThanOrEqual(0.02, $durations[3]);
    }

    public function testStatementCacheReusesStatementsAcrossFetchMethods(): void
    {
        $pdo = self::countingPdo();
        $connection = new Connection($pdo);
        $sql = 'SELECT ? AS value';

        self::assertSame('first', $connection->queryOne($sql, ['first']));
        self::assertSame(['second'], $connection->queryColumn($sql, ['second']));
        self::assertSame('third', $connection->queryAll($sql, ['third'])[0][0]);
        $row = $connection->selectRow($sql, ['fourth']);
        self::assertNotNull($row);
        self::assertSame('fourth', $row->value);
        self::assertSame('fifth', $connection->select($sql, ['fifth'])[0]->value);
        self::assertSame(1, $pdo->prepares);
    }

    public function testStatementCacheIsPerConnection(): void
    {
        $first_pdo = self::countingPdo();
        $second_pdo = self::countingPdo();
        $first = new Connection($first_pdo);
        $second = new Connection($second_pdo);

        self::assertSame(1, $first->selectOne('SELECT 1'));
        self::assertSame(1, $second->selectOne('SELECT 1'));
        self::assertSame(1, $first->selectOne('SELECT 1'));
        self::assertSame(1, $first_pdo->prepares);
        self::assertSame(1, $second_pdo->prepares);
    }

    public function testStatementCacheDoesNotReuseLiveCursor(): void
    {
        $pdo = self::countingPdo();
        $connection = new Connection($pdo);
        $sql = 'SELECT 1 AS value UNION ALL SELECT 2 AS value';

        $cursor = $connection->selectCursor($sql);
        self::assertSame(1, $cursor->current()->value);
        self::assertSame(1, $pdo->prepares);

        self::assertSame(1, $connection->selectOne($sql));
        self::assertSame(2, $pdo->prepares);

        $cursor->next();
        self::assertSame(2, $cursor->current()->value);
        $cursor->next();
        self::assertFalse($cursor->valid());

        self::assertSame(1, $connection->selectOne($sql));
        self::assertSame(2, $pdo->prepares);
    }

    public function testStatementCacheReleasesAbandonedCursor(): void
    {
        $pdo = self::countingPdo();
        $connection = new Connection($pdo);
        $sql = 'SELECT 1 AS value UNION ALL SELECT 2 AS value';

        $cursor = $connection->selectCursor($sql);
        self::assertSame(1, $cursor->current()->value);
        unset($cursor);

        self::assertSame(1, $connection->selectOne($sql));
        self::assertSame(1, $pdo->prepares);
    }

    public function testStatementCacheDiscardsFailedExecution(): void
    {
        $pdo = self::countingPdo();
        $connection = new Connection($pdo);
        $connection->exec('CREATE TABLE cache_test (id INTEGER PRIMARY KEY)');
        $sql = 'INSERT INTO cache_test (id) VALUES (?)';

        $connection->insert($sql, [1]);
        try {
            $connection->insert($sql, [1]);
            self::fail('Expected QueryException');
        } catch (QueryException) {
            $connection->insert($sql, [2]);
        }

        self::assertSame(2, $pdo->prepares);
    }

    public function testUpdate(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);

        $affected = $this->connection->update('UPDATE pfx_users SET name = ? WHERE id = ?', ['Jane', 1]);

        self::assertSame(1, $affected);

        $row = $this->connection->selectRow('SELECT name FROM pfx_users WHERE id = ?', [1]);
        self::assertNotNull($row);
        self::assertSame('Jane', self::col($row, 'name'));
    }

    public function testUpdateReturnsZeroWhenNoMatch(): void
    {
        $affected = $this->connection->update('UPDATE pfx_users SET name = ? WHERE id = ?', ['Jane', 999]);

        self::assertSame(0, $affected);
    }

    public function testDelete(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Jane', 'jane@example.com']);

        $affected = $this->connection->delete('DELETE FROM pfx_users WHERE name = ?', ['John']);

        self::assertSame(1, $affected);

        $results = $this->connection->select('SELECT name FROM pfx_users');
        self::assertCount(1, $results);
    }

    public function testQueryExceptionOnBadSql(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->select('SELECT * FROM pfx_nonexistent_table');
    }

    public function testQueryExceptionContainsSqlAndBindings(): void
    {
        try {
            $this->connection->select('SELECT * FROM pfx_bad_table WHERE x = ?', ['hello']);
            self::fail('Expected QueryException');
        } catch (QueryException $e) {
            self::assertSame('SELECT * FROM pfx_bad_table WHERE x = ?', $e->sql);
            self::assertSame(['hello'], $e->bindings);
            self::assertNotEmpty($e->getMessage());
        }
    }

    public function testTransaction(): void
    {
        $result = $this->connection->transaction(function () {
            $this->connection->insert(
                'INSERT INTO pfx_users (name, email) VALUES (?, ?)',
                ['John', 'john@example.com'],
            );

            return 'done';
        });

        self::assertSame('done', $result);

        $results = $this->connection->select('SELECT * FROM pfx_users');
        self::assertCount(1, $results);
    }

    public function testTransactionRollsBackOnException(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Test error');

        try {
            $this->connection->transaction(function () {
                $this->connection->insert(
                    'INSERT INTO pfx_users (name, email) VALUES (?, ?)',
                    ['John', 'john@example.com'],
                );
                throw new RuntimeException('Test error');
            });
        } finally {
            $results = $this->connection->select('SELECT * FROM pfx_users');
            self::assertCount(0, $results);
        }
    }

    public function testTransactionRetriesOnConcurrencyError(): void
    {
        $callCount = 0;

        $result = $this->connection->transaction(function () use (&$callCount) {
            $callCount++;

            if ($callCount === 1) {
                $pdo = new PDOException('Deadlock');
                $ref = new ReflectionProperty(PDOException::class, 'code');
                $ref->setValue($pdo, '40001');
                throw new QueryException('SELECT 1', [], $pdo);
            }

            return 'success';
        }, attempts: 3);

        self::assertSame('success', $result);
        self::assertSame(2, $callCount);
    }

    public function testTransactionThrowsAfterAllAttempts(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->transaction(function () {
            $pdo = new PDOException('Deadlock');
            $ref = new ReflectionProperty(PDOException::class, 'code');
            $ref->setValue($pdo, '40001');
            throw new QueryException('SELECT 1', [], $pdo);
        }, attempts: 2);
    }

    public function testTransactionRollsBackOnNonConcurrencyExceptionDuringRetry(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageExact('Fatal error');

        $this->connection->transaction(function () {
            throw new RuntimeException('Fatal error');
        }, attempts: 3);
    }

    public function testTransactionRollsBackOnNonConcurrencyQueryExceptionDuringRetry(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->transaction(function () {
            $pdo = new PDOException('Syntax error');
            $ref = new ReflectionProperty(PDOException::class, 'code');
            $ref->setValue($pdo, '42000');
            throw new QueryException('BAD SQL', [], $pdo);
        }, attempts: 3);
    }

    public function testBeginCommit(): void
    {
        $this->connection->beginTransaction();
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->commit();

        $results = $this->connection->select('SELECT * FROM pfx_users');
        self::assertCount(1, $results);
    }

    public function testBeginRollBack(): void
    {
        $this->connection->beginTransaction();
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);
        $this->connection->rollBack();

        $results = $this->connection->select('SELECT * FROM pfx_users');
        self::assertCount(0, $results);
    }

    public function testDriver(): void
    {
        self::assertSame(Driver::SQLite, $this->connection->driver());
    }

    public function testGrammar(): void
    {
        self::assertInstanceOf(SqliteGrammar::class, $this->connection->grammar());
    }

    public function testTablePrefix(): void
    {
        self::assertSame('pfx_', $this->connection->prefix());
        self::assertSame('pfx_foo', $this->connection->prefix('foo'));
    }

    public function testBindsNullValues(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', null]);

        $row = $this->connection->selectRow('SELECT email FROM pfx_users WHERE id = ?', [1]);
        self::assertNotNull($row);
        self::assertNull(self::col($row, 'email'));
    }

    public function testBindsIntegerValues(): void
    {
        $this->connection->insert(
            'INSERT INTO pfx_users (name, email, active) VALUES (?, ?, ?)',
            ['John', 'j@j.com', 0],
        );

        $row = $this->connection->selectRow('SELECT active FROM pfx_users WHERE id = ?', [1]);
        self::assertNotNull($row);
        self::assertSame(0, self::col($row, 'active'));
    }

    // ─── quote() ──────────────────────────────────────────────────────

    public function testQuoteNull(): void
    {
        self::assertSame('NULL', $this->connection->quote(null));
    }

    public function testQuoteInteger(): void
    {
        self::assertSame('42', $this->connection->quote(42));
    }

    public function testQuoteFloat(): void
    {
        self::assertSame('3.14', $this->connection->quote(3.14));
    }

    public function testQuoteString(): void
    {
        $quoted = $this->connection->quote("it's a test");

        self::assertStringContainsString('it', $quoted);
        self::assertStringStartsWith("'", $quoted);
    }

    // ─── run() ────────────────────────────────────────────────────────

    public function testExecReturnsAffectedRows(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);

        $affected = $this->connection->exec('DELETE FROM pfx_users');

        self::assertSame(1, $affected);
    }

    public function testExecThrowsOnBadSql(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->exec('DELETE FROM pfx_nonexistent_table');
    }

    // ─── queryOne() ───────────────────────────────────────────────────

    public function testQueryOne(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['John', 'john@example.com']);

        $result = $this->connection->queryOne('SELECT name FROM pfx_users WHERE id = ?', [1]);

        self::assertSame('John', $result);
    }

    public function testQueryOneThrowsWhenNoResult(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->queryOne('SELECT name FROM pfx_users WHERE id = ?', [999]);
    }

    // ─── queryColumn() ────────────────────────────────────────────────

    public function testQueryColumn(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Alice', 'a@a.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Bob', 'b@b.com']);

        $result = $this->connection->queryColumn('SELECT name FROM pfx_users ORDER BY name');

        self::assertSame(['Alice', 'Bob'], $result);
    }

    public function testQueryColumnCastsToStrings(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Alice', 'a@a.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Bob', 'b@b.com']);

        $result = $this->connection->queryColumn('SELECT id FROM pfx_users ORDER BY id');

        self::assertSame(['1', '2'], $result);
    }

    public function testQueryColumnReturnsEmptyArray(): void
    {
        $result = $this->connection->queryColumn('SELECT name FROM pfx_users');

        self::assertSame([], $result);
    }

    // ─── queryAll() ───────────────────────────────────────────────────

    public function testQueryAll(): void
    {
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Alice', 'a@a.com']);
        $this->connection->insert('INSERT INTO pfx_users (name, email) VALUES (?, ?)', ['Bob', 'b@b.com']);

        $result = $this->connection->queryAll('SELECT name, email FROM pfx_users ORDER BY name');

        self::assertCount(2, $result);
        self::assertContains('Alice', $result[0]);
        self::assertContains('a@a.com', $result[0]);
        self::assertContains('Bob', $result[1]);
        self::assertContains('b@b.com', $result[1]);
    }

    // ─── exec() exception ─────────────────────────────────────────────

    public function testExecThrowsQueryException(): void
    {
        $this->expectException(QueryException::class);

        $this->connection->exec('INSERT INTO pfx_nonexistent_table VALUES (1)');
    }

    public function testExecThrowsQueryExceptionWhenPdoReturnsFalse(): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('getAttribute')->willReturnMap([
            [PDO::ATTR_DRIVER_NAME, 'pgsql'],
        ]);
        $pdo->method('exec')->willReturn(false);

        $connection = new Connection(pdo: $pdo);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageExact('Failed to execute SQL');

        $connection->exec('SELECT 1');
    }

    // ─── Binds float values ───────────────────────────────────────────

    public function testBindsFloatValues(): void
    {
        $this->connection->exec('CREATE TABLE pfx_scores (id INTEGER PRIMARY KEY, score REAL)');
        $this->connection->insert('INSERT INTO pfx_scores (score) VALUES (?)', [3.14]);

        $row = $this->connection->selectRow('SELECT score FROM pfx_scores WHERE id = ?', [1]);
        self::assertNotNull($row);
        self::assertEquals(3.14, self::col($row, 'score'));
    }
}
