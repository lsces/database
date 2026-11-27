<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\Adaptors\FirebirdAdaptor;
use Fisharebest\Database\Adaptors\MySQLAdaptor;
use Fisharebest\Database\Adaptors\PostgreSQLAdaptor;
use Fisharebest\Database\Adaptors\SQLiteAdaptor;
use Fisharebest\Database\Adaptors\SQLServerAdaptor;
use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Grammar\FirebirdGrammar;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\Grammar\MariaDbGrammar;
use Fisharebest\Database\Query\Grammar\MySqlGrammar;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\Grammar\SqlServerGrammar;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\SearchedCaseExpression;
use Fisharebest\Database\Schema\Introspection\Parser\FirebirdParser;
use Fisharebest\Database\Schema\Introspection\Parser\Parser;
use Fisharebest\Database\Schema\Introspection\Parser\PostgreSQLParser;
use Fisharebest\Database\Schema\Introspection\Parser\SQLServerParser;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Generator;
use InvalidArgumentException;
use NoDiscard;
use Override;
use PDO;
use Pdo\Sqlite;
use PDOException;
use PDOStatement;
use stdClass;
use Throwable;

use function addcslashes;
use function array_is_list;
use function array_map;
use function is_array;
use function is_string;
use function iterator_to_array;
use function preg_match;
use function stripos;
use function substr;

use const PHP_VERSION_ID;

/**
 * Wraps PDO directly. One instance per database connection.
 */
final class Connection implements ConnectionInterface
{
    private readonly Driver $driver;
    private readonly GrammarInterface $grammar;
    private StatementCacheInterface|null $statement_cache = null;
    private StatementLoggerInterface|null $statement_logger = null;
    private bool $restore_autocommit = false;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $prefix = '',
    ) {
        $driver_name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        assert(is_string($driver_name)); // PHPStan thinks all attributes are mixed

        if ($driver_name === 'mysql') {
            $version = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            assert(is_string($version)); // PHPStan thinks all attributes are mixed

            if (stripos($version, 'mariadb') !== false) {
                $this->driver = Driver::MariaDB;
            } else {
                $this->driver = Driver::MySQL;
            }
        } else {
            $this->driver = Driver::from($driver_name);
        }

        if ($this->driver !== Driver::Firebird) {
            $this->statement_cache = new ArrayStatementCache();
        }

        $this->grammar = match ($this->driver) {
            Driver::MySQL      => new MySqlGrammar($prefix),
            Driver::MariaDB    => new MariaDbGrammar($prefix),
            Driver::PostgreSQL => new PostgreSqlGrammar($prefix),
            Driver::SQLite     => new SqliteGrammar($prefix),
            Driver::SqlServer  => new SqlServerGrammar($prefix),
            Driver::Firebird   => new FirebirdGrammar($prefix),
        };

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);

        if ($this->driver === Driver::MySQL || $this->driver === Driver::MariaDB) {
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }

        if ($this->driver === Driver::SqlServer) {
            $pdo->setAttribute(PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE, true);
        }

        if ($this->driver === Driver::SQLite) {
            // SQLite's LIKE ignores column collation and is case-insensitive (ASCII) by default.
            // Force case-sensitive LIKE so behaviour matches the other engines, whose schema is
            // built with case-sensitive (binary) collations.
            $pdo->exec('PRAGMA case_sensitive_like = ON');

            // SQLite's parser recognises REGEXP(), but the implementation needs to be registered
            $regexp = static function (string|null $value, string|null $pattern): bool {
                if ($pattern === null || $value === null) {
                    return false;
                }

                $pattern = '~' . addcslashes($pattern, '~') . '~';

                return preg_match($pattern, $value) === 1;
            };

            if ($this->pdo instanceof Sqlite) {
                $this->pdo->createFunction('REGEXP', $regexp, 2);
            } else {
                $this->pdo->sqliteCreateFunction('REGEXP', $regexp, 2);
            }
        }
    }

    /**
     * Create adaptors on demand to avoid creating circular references between the connection and the adaptor.
     */
    #[Override]
    public function adaptor(): AdaptorInterface
    {
        return match ($this->driver) {
            Driver::Firebird   => new FirebirdAdaptor(new FirebirdParser(), $this, $this->prefix),
            Driver::MySQL,
            Driver::MariaDB    => new MySQLAdaptor(new Parser(), $this, $this->prefix),
            Driver::PostgreSQL => new PostgreSQLAdaptor(new PostgreSQLParser(), $this, $this->prefix),
            Driver::SQLite     => new SQLiteAdaptor(new Parser(), $this, $this->prefix),
            Driver::SqlServer  => new SQLServerAdaptor(new SQLServerParser(), $this, $this->prefix),
        };
    }

    /**
     * @param Closure(QueryBuilder): QueryBuilder $condition
     */
    #[NoDiscard]
    public function caseWhen(Closure $condition, Expression|float|int|string|null $result): SearchedCaseExpression
    {
        return (new SearchedCaseExpression($this, $this->grammar, []))->when($condition, $result);
    }

    public function dropTableIfExists(string $table): void
    {
        $name = $this->grammar->quoteIdentifier($this->prefix . $table);

        if ($this->driver === Driver::Firebird) {
            if ($this->hasTable(table: $table)) {
                $this->exec('DROP TABLE ' . $name);
            }

            return;
        }

        $this->exec('DROP TABLE IF EXISTS ' . $name);
    }

    #[NoDiscard]
    public function hasColumn(string $table, string $column): bool
    {
        return $this->adaptor()->hasColumn($table, $column);
    }

    #[NoDiscard]
    public function hasTable(string $table): bool
    {
        return $this->adaptor()->hasTable($table);
    }

    /**
     * @param Closure(): void $callback
     */
    public function identityInsert(string $table, Closure $callback): void
    {
        $this->grammar->identityInsert($this, $table, $callback);
    }

    #[NoDiscard]
    public function introspect(): Schema
    {
        return $this->adaptor()->introspectSchema()->withoutPrefix($this->prefix);
    }

    public function migrate(Schema $target, MigrationMode $mode, bool $execute): Sql
    {
        (new Validator())->validateSchema($target);

        $source = $this->adaptor()->introspectSchema();
        $sql    = $this->adaptor()
            ->migrate(source: $source, target: $target->withPrefix($this->prefix), mode: $mode);

        if (!$execute) {
            return $sql;
        }

        $statements = iterator_to_array($sql, false);

        if ($statements === []) {
            return $sql;
        }

        if ($this->driver === Driver::SQLite) {
            if ($this->pdo->inTransaction()) {
                throw new DatabaseException('Cannot execute a SQLite migration inside an existing transaction');
            }

            if ((int) $this->queryOne('PRAGMA foreign_keys') !== 1) {
                throw new DatabaseException('SQLite migrations require foreign key enforcement to be enabled');
            }

            $this->exec('PRAGMA foreign_keys = OFF');
        }

        try {
            $this->grammar->transactionDDL($this, function () use ($statements): void {
                foreach ($statements as $statement) {
                    $this->exec($statement);
                }

                if ($this->driver === Driver::SQLite && $this->queryAll('PRAGMA foreign_key_check') !== []) {
                    throw new DatabaseException('SQLite migration would violate foreign key constraints');
                }
            });
        } finally {
            if ($this->driver === Driver::SQLite) {
                $this->exec('PRAGMA foreign_keys = ON');

                if ((int) $this->queryOne('PRAGMA foreign_keys') !== 1) {
                    throw new DatabaseException('Failed to restore SQLite foreign key enforcement after migration');
                }
            }
        }

        return $sql;
    }

    #[NoDiscard]
    public function now(): RawExpression
    {
        $timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $value     = $timestamp->format('Y-m-d H:i:s.u');

        if ($this->driver === Driver::Firebird) {
            $value = substr($value, 0, -2);
        }

        return new RawExpression('?', [$value]);
    }

    #[NoDiscard]
    public function query(string|null $table = null): QueryBuilder
    {
        $query_builder = new QueryBuilder($this, $this->grammar);

        if ($table === null) {
            return $query_builder;
        }

        return $query_builder->from($table);
    }

    /**
     * @param Closure(): void $callback
     */
    public function transactionDDL(Closure $callback): void
    {
        $this->grammar->transactionDDL($this, $callback);
    }

    #[NoDiscard]
    public function wrapColumn(string $column): string
    {
        return $this->grammar->wrapColumn($column);
    }

    #[NoDiscard]
    public function wrapTable(string $table): string
    {
        return $this->grammar->wrapTable($table);
    }

    /**
     * @template T of object
     *
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return list<T>
     */
    #[Override]
    public function select(string $sql, array $bindings = [], string $class = stdClass::class): array
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);

        try {
            $lobs = $this->lobColumns($statement);

            if ($lobs !== []) {
                $result = [];

                while (($row = $this->fetchObjectWithLobs($statement, $class, $lobs)) !== false) {
                    $result[] = $row;
                }

                return $result;
            }

            /** @var list<T> $result */
            $result = $statement->fetchAll(PDO::FETCH_CLASS, $class);

            return $result;
        } finally {
            $this->release($sql, $bindings, $statement, $cache);
        }
    }

    /**
     * @template T of object
     *
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return T|null
     */
    #[Override]
    public function selectRow(string $sql, array $bindings = [], string $class = stdClass::class): object|null
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);

        try {
            $result = $this->fetchObjectWithLobs($statement, $class, $this->lobColumns($statement));

            if ($result === false) {
                return null;
            }

            return $result;
        } finally {
            $this->release($sql, $bindings, $statement, $cache);
        }
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[Override]
    public function selectOne(string $sql, array $bindings = []): bool|float|int|string|null
    {
        return $this->selectRow($sql, $bindings, Pluck::class)?->value();
    }

    /**
     * @template T of object
     *
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return Generator<int, T>
     */
    #[Override]
    public function selectCursor(string $sql, array $bindings = [], string $class = stdClass::class): Generator
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);

        try {
            $lobs = $this->lobColumns($statement);

            while (($row = $this->fetchObjectWithLobs($statement, $class, $lobs)) !== false) {
                yield $row;
            }
        } finally {
            $this->release($sql, $bindings, $statement, $cache);
        }
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[Override]
    public function insert(string $sql, array $bindings = []): void
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);
        $this->release($sql, $bindings, $statement, $cache);
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[Override]
    public function update(string $sql, array $bindings = []): int
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);

        try {
            return $statement->rowCount();
        } finally {
            $this->release($sql, $bindings, $statement, $cache);
        }
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[Override]
    public function delete(string $sql, array $bindings = []): int
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bindings, $cache);

        try {
            return $statement->rowCount();
        } finally {
            $this->release($sql, $bindings, $statement, $cache);
        }
    }

    #[Override]
    public function exec(string $sql): int
    {
        $start = hrtime(true);

        try {
            $result = $this->pdo->exec($sql);
            if ($result === false) {
                throw new PDOException('Failed to execute SQL');
            }
        } catch (PDOException $e) {
            $error = new QueryException($sql, [], $e);
            $this->statement_logger?->log($sql, [], (hrtime(true) - $start) / 1e9, $error);

            throw $error;
        }

        $this->statement_logger?->log($sql, [], (hrtime(true) - $start) / 1e9, null);

        return $result;
    }

    #[Override]
    public function lastInsertId(): int
    {
        $id = (int) $this->pdo->lastInsertId();

        // Drivers can return "0" or false for errors.
        if ($id === 0) {
            throw new DatabaseException('Failed to retrieve last insert ID');
        }

        return $id;
    }

    #[Override]
    public function beginTransaction(): void
    {
        if (!$this->usesLegacyFirebirdTransactions() || !$this->pdo->getAttribute(PDO::ATTR_AUTOCOMMIT)) {
            $this->pdo->beginTransaction();

            return;
        }

        // Before PHP 8.4, disabling autocommit closes Firebird's implicit transaction
        // and prevents statements in the explicit transaction from being auto-committed.
        // https://github.com/php/php-src/issues/8735
        $this->setAutocommit(enabled: false);
        $this->restore_autocommit = true;

        try {
            if (!$this->pdo->beginTransaction()) {
                throw new PDOException('Failed to begin transaction');
            }
        } catch (PDOException $e) {
            $this->restoreAutocommit();

            throw $e;
        }
    }

    #[Override]
    public function commit(): void
    {
        if ($this->pdo->commit()) {
            $this->restoreAutocommit();
        }
    }

    #[Override]
    public function rollBack(): void
    {
        if ($this->pdo->rollBack()) {
            $this->restoreAutocommit();
        }
    }

    /**
     * Execute a callback within a transaction, retrying on concurrency errors.
     * @template T
     *
     * @param Closure(): T $callback
     * @param int          $attempts Number of attempts (1 = no retry)
     *
     * @return T
     */
    #[Override]
    public function transaction(Closure $callback, int $attempts = 1): mixed
    {
        for ($attempt = 1; $attempt < $attempts; $attempt++) {
            $this->beginTransaction();

            try {
                $result = $callback();
                $this->commit();

                return $result;
            } catch (QueryException $e) {
                $this->rollBack();
                $previous = $e->getPrevious();

                if (!$previous instanceof PDOException || !$this->adaptor()->isConcurrencyError($previous)) {
                    throw $e;
                }

                // Brief sleep before retry, with exponential backoff
                usleep(2 ** ($attempt - 1) * 50_000);
            } catch (Throwable $e) {
                $this->rollBack();

                throw $e;
            }
        }

        // Final attempt — no retry on concurrency errors
        $this->beginTransaction();

        try {
            $result = $callback();
            $this->commit();

            return $result;
        } catch (Throwable $e) {
            $this->rollBack();

            throw $e;
        }
    }

    #[Override]
    public function driver(): Driver
    {
        return $this->driver;
    }

    #[Override]
    public function grammar(): GrammarInterface
    {
        return $this->grammar;
    }

    #[Override]
    public function prefix(string $identifier = ''): string
    {
        return $this->prefix . $identifier;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function setStatementCache(StatementCacheInterface|null $statement_cache): void
    {
        // Firebird's prepared statements retain metadata locks, preventing schema changes.
        if ($this->driver !== Driver::Firebird) {
            $this->statement_cache = $statement_cache;
        }
    }

    public function setStatementLogger(StatementLoggerInterface|null $statement_logger): void
    {
        $this->statement_logger = $statement_logger;
    }

    public function statementCache(): StatementCacheInterface|null
    {
        return $this->statement_cache;
    }

    public function statementLogger(): StatementLoggerInterface|null
    {
        return $this->statement_logger;
    }

    #[Override]
    public function quote(float|int|string|null $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $this->pdo->quote($value);
    }

    // The queryOne/queryColumn/queryAll helpers below run raw SQL and exist specifically
    // for the schema builder's catalog introspection (information_schema, pg_catalog,
    // sqlite_master, pragma_*, Firebird RDB$…).  They deliberately do NOT use the query
    // builder: catalog queries need raw, dialect-specific FROM sources the builder cannot
    // model — schema-qualified system tables (which the builder would prefix and mis-quote),
    // table-valued functions with bound arguments (e.g. pragma_table_xinfo(?)), and joins
    // across catalog tables with functional predicates (ANY(indkey), array_position(), …).
    // Adding fromRaw()/joinRaw() escape hatches would only wrap the same raw SQL in extra
    // ceremony, and would invert the layering (introspection sits below the query builder).

    /**
     * @param list<float|int|string> $bind_values
     */
    #[Override]
    public function queryOne(string $sql, array $bind_values = []): string
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bind_values, $cache);

        try {
            $result = $statement->fetchColumn();

            if ($result === false) {
                throw new QueryException($sql, $bind_values, new PDOException('No result'));
            }

            return (string) $result;
        } finally {
            $this->release($sql, $bind_values, $statement, $cache);
        }
    }

    /**
     * @param list<float|int|string> $bind_values
     *
     * @return list<string>
     */
    #[Override]
    public function queryColumn(string $sql, array $bind_values = []): array
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bind_values, $cache);

        try {
            /** @var list<float|int|string|null> $result */
            $result = $statement->fetchAll(PDO::FETCH_COLUMN, 0);

            return array_map(strval(...), $result);
        } finally {
            $this->release($sql, $bind_values, $statement, $cache);
        }
    }

    /**
     * @param list<float|int|string|null> $bind_values
     *
     * @return list<array<float|int|string|null>>
     */
    #[Override]
    public function queryAll(string $sql, array $bind_values = []): array
    {
        $cache     = $this->statement_cache;
        $statement = $this->execute($sql, $bind_values, $cache);

        try {
            /** @var list<array<float|int|string|null>> $result */
            $result = $statement->fetchAll(PDO::FETCH_BOTH);

            return $result;
        } finally {
            $this->release($sql, $bind_values, $statement, $cache);
        }
    }

    /**
     * pdo_firebird returns a zero-length BLOB as NULL, and a BLOB cannot be tested for emptiness in SQL.  So, on Firebird,
     * a NULL in a BLOB column is read as an empty string.  (A BLOB column that must hold a real NULL cannot be distinguished.)
     *
     * @return array<int,array{string,bool}> [name, is BLOB] of every column, indexed by position - but only if there is a BLOB column, else empty.
     */
    private function lobColumns(PDOStatement $statement): array
    {
        if ($this->driver !== Driver::Firebird) {
            return [];
        }

        $columns = [];
        $any_lob = false;

        for ($i = 0, $n = $statement->columnCount(); $i < $n; $i++) {
            $meta = $statement->getColumnMeta($i);
            $name = is_array($meta) && is_string($meta['name'] ?? null) ? $meta['name'] : (string) $i;

            // pdo_firebird reports a BLOB as PARAM_STR, length 8 (the blob id), and a negative precision.
            $is_lob      = is_array($meta) && (($meta['pdo_type'] ?? null) === PDO::PARAM_LOB || ($meta['precision'] ?? 0) < 0);
            $columns[$i] = [$name, $is_lob];
            $any_lob     = $any_lob || $is_lob;
        }

        return $any_lob ? $columns : [];
    }

    /**
     * @template T of object
     *
     * @param class-string<T>   $class
     * @param array<int,array{string,bool}> $columns See lobColumns().  Empty means there are no BLOB columns to fix.
     *
     * @return T|false
     */
    private function fetchObjectWithLobs(PDOStatement $statement, string $class, array $columns): object|false
    {
        if ($columns === []) {
            return $statement->fetchObject($class);
        }

        $values = $statement->fetch(PDO::FETCH_NUM);

        if ($values === false) {
            return false;
        }

        $row = new $class();

        foreach ($values as $index => $value) {
            [$name, $is_lob] = $columns[$index];

            $row->$name = $value === null && $is_lob ? '' : $value;
        }

        return $row;
    }

    /**
     * @param array<float|int|string|null> $bindings
     */
    private function execute(string $sql, array $bindings, StatementCacheInterface|null $cache): PDOStatement
    {
        if (!array_is_list($bindings)) {
            throw new InvalidArgumentException('Bindings must be a list.');
        }

        $start = hrtime(true);

        try {
            $statement = $cache?->take($sql) ?? $this->pdo->prepare($sql);
            $this->bindValues($statement, $bindings);
            $statement->execute();
        } catch (PDOException $e) {
            $error = new QueryException($sql, $bindings, $e);
            $this->statement_logger?->log($sql, $bindings, (hrtime(true) - $start) / 1e9, $error);

            throw $error;
        }

        $this->statement_logger?->log($sql, $bindings, (hrtime(true) - $start) / 1e9, null);

        return $statement;
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    private function release(
        string $sql,
        array $bindings,
        PDOStatement $statement,
        StatementCacheInterface|null $cache,
    ): void {
        if ($statement->closeCursor() === false) {
            throw new QueryException($sql, $bindings, new PDOException('Failed to close cursor'));
        }

        $cache?->put($sql, $statement);
    }

    private function restoreAutocommit(): void
    {
        if ($this->restore_autocommit) {
            $this->setAutocommit(enabled: true);
            $this->restore_autocommit = false;
        }
    }

    private function setAutocommit(bool $enabled): void
    {
        if (!$this->pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, $enabled)) {
            throw new DatabaseException('Failed to change PDO autocommit mode');
        }
    }

    private function usesLegacyFirebirdTransactions(): bool
    {
        return PHP_VERSION_ID < 80400 && $this->driver === Driver::Firebird;
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    private function bindValues(PDOStatement $statement, array $bindings): void
    {
        foreach ($bindings as $index => $value) {
            $type = match (true) {
                is_int($value)  => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };

            $statement->bindValue($index + 1, $value, $type);
        }
    }
}
