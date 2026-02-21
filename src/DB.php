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
use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Query\AliasedExpression;
use Fisharebest\Database\Query\ArithmeticExpression;
use Fisharebest\Database\Query\ArithmeticOperator;
use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\ColumnExpression;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\GroupConcatExpression;
use Fisharebest\Database\Query\LengthExpression;
use Fisharebest\Database\Query\Ordinal;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\SearchedCaseExpression;
use Fisharebest\Database\Query\SimpleCaseExpression;
use Fisharebest\Database\Query\SubstringExpression;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\DatetimeType;
use Fisharebest\Database\Schema\FloatType;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\VarcharType;
use NoDiscard;
use PDO;
use Pdo\Firebird;
use Pdo\Mysql;
use Pdo\Pgsql;
use Pdo\Sqlite;
use RuntimeException;
use SortDirection;

use function implode;
use function iterator_to_array;
use function sprintf;
use function substr;

/**
 * @api
 */
class DB
{
    private static Connection|null $connection = null;

    // PHP 8.3 doesn't know about the subclasses, so we have to list them all explicitly
    public static function attach(PDO $pdo, string $prefix = ''): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $statement = $pdo->query('PRAGMA foreign_keys');

            if ($statement === false) {
                throw new DatabaseException('SQLite connections must enable foreign key enforcement before attaching');
            }

            $foreign_keys_enabled = (int) $statement->fetchColumn() === 1;
            $statement->closeCursor();

            if (!$foreign_keys_enabled) {
                throw new DatabaseException('SQLite connections must enable foreign key enforcement before attaching');
            }
        }

        if (self::$connection !== null) {
            self::disconnect();
        }

        self::$connection = new Connection($pdo, $prefix);
    }

    public static function disconnect(): void
    {
        self::$connection = null;
    }

    #[NoDiscard]
    public static function query(string|null $table = null): QueryBuilder
    {
        $query_builder = new QueryBuilder(self::connection(), self::connection()->grammar());

        if ($table === null) {
            return $query_builder;
        }

        return $query_builder->from($table);
    }

    /**
     * Execute a callback within a transaction, retrying on concurrency errors.
     *
     * @template T
     * @param Closure(): T $callback
     *
     * @return T
     */
    public static function transaction(Closure $callback, int $attempts = 1): mixed
    {
        return self::connection()->transaction($callback, $attempts);
    }

    /**
     * Execute DDL statements in a transaction where supported.
     * MySQL/MariaDB do not support transactional DDL, so the callback runs without a transaction.
     *
     * @param Closure(): void $callback
     */
    public static function transactionDDL(Closure $callback): void
    {
        $connection = self::connection();

        $connection->grammar()->transactionDDL($connection, $callback);
    }

    public static function connection(): Connection
    {
        return self::$connection ?? throw new RuntimeException('Not connected - call DB::connect() first');
    }

    /**
     * Quote a column identifier for use in raw SQL expressions.
     * Handles column, table.column, and column AS alias.
     */
    #[NoDiscard]
    public static function wrapColumn(string $column): string
    {
        return self::connection()->grammar()->wrapColumn($column);
    }

    /**
     * Quote a table name for use in raw SQL expressions.
     * Applies the table prefix if one was configured.
     */
    #[NoDiscard]
    public static function wrapTable(string $table): string
    {
        return self::connection()->grammar()->wrapTable($table);
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public static function raw(string $sql, array $bindings = []): RawExpression
    {
        return new RawExpression($sql, $bindings);
    }

    #[NoDiscard]
    public static function alias(Expression|string $expression, string $alias): AliasedExpression
    {
        return new AliasedExpression($expression, $alias);
    }

    #[NoDiscard]
    public static function column(string $column): ColumnExpression
    {
        return new ColumnExpression($column);
    }

    #[NoDiscard]
    public static function ordinal(int $position): Ordinal
    {
        return new Ordinal($position);
    }

    #[NoDiscard]
    public static function ascending(Expression|Ordinal|string $column): ColumnOrderClause
    {
        return self::order(column: $column, direction: SortDirection::Ascending);
    }

    #[NoDiscard]
    public static function descending(Expression|Ordinal|string $column): ColumnOrderClause
    {
        return self::order(column: $column, direction: SortDirection::Descending);
    }

    #[NoDiscard]
    public static function order(Expression|Ordinal|string $column, SortDirection $direction): ColumnOrderClause
    {
        return new ColumnOrderClause(column: $column, direction: $direction);
    }

    #[NoDiscard]
    public static function value(float|int|string $value): RawExpression
    {
        return new RawExpression('?', [$value]);
    }

    /**
     * Capture the PHP clock in UTC, using the precision of the database's datetime columns.
     */
    #[NoDiscard]
    public static function now(): RawExpression
    {
        $timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $value     = $timestamp->format('Y-m-d H:i:s.u');

        if (self::connection()->driver() === Driver::Firebird) {
            $value = substr($value, 0, -2);
        }

        return self::value($value);
    }

    #[NoDiscard]
    public static function avg(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('AVG(%s)', [$column]);
    }

    #[NoDiscard]
    public static function count(Expression|string $column = '*'): FunctionExpression
    {
        return new FunctionExpression('COUNT(%s)', [$column]);
    }

    #[NoDiscard]
    public static function countDistinct(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('COUNT(DISTINCT %s)', [$column]);
    }

    #[NoDiscard]
    public static function max(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('MAX(%s)', [$column]);
    }

    #[NoDiscard]
    public static function min(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('MIN(%s)', [$column]);
    }

    #[NoDiscard]
    public static function sum(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('SUM(%s)', [$column]);
    }

    #[NoDiscard]
    public static function groupConcat(Expression|string $column, string $separator = ','): GroupConcatExpression
    {
        return new GroupConcatExpression($column, $separator);
    }

    #[NoDiscard]
    public static function listagg(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('LISTAGG(%s)', [$column]);
    }

    #[NoDiscard]
    public static function coalesce(Expression ...$arguments): FunctionExpression
    {
        $sql = sprintf('COALESCE(%s)', implode(', ', array_map(static fn (mixed $x): string => '%s', $arguments)));

        return new FunctionExpression($sql, $arguments);
    }

    #[NoDiscard]
    public static function greatest(Expression ...$arguments): FunctionExpression
    {
        $sql = sprintf('GREATEST(%s)', implode(', ', array_map(static fn (mixed $x): string => '%s', $arguments)));

        return new FunctionExpression($sql, $arguments);
    }

    #[NoDiscard]
    public static function least(Expression ...$arguments): FunctionExpression
    {
        $sql = sprintf('LEAST(%s)', implode(', ', array_map(static fn (mixed $x): string => '%s', $arguments)));

        return new FunctionExpression($sql, $arguments);
    }

    #[NoDiscard]
    public static function nullIf(Expression|string $column, Expression|int|string $value): FunctionExpression
    {
        if (!$value instanceof Expression) {
            $value = new RawExpression('?', [$value]);
        }

        return new FunctionExpression('NULLIF(%s, %s)', [$column, $value]);
    }

    #[NoDiscard]
    public static function case(Expression|string $column): SimpleCaseExpression
    {
        return new SimpleCaseExpression($column);
    }

    /**
     * @param Closure(QueryBuilder): QueryBuilder $condition
     */
    #[NoDiscard]
    public static function caseWhen(
        Closure $condition,
        Expression|float|int|string|null $result,
    ): SearchedCaseExpression {
        $connection = self::connection();

        return (new SearchedCaseExpression($connection, $connection->grammar(), []))->when($condition, $result);
    }

    #[NoDiscard]
    public static function add(Expression $left, Expression $right): ArithmeticExpression
    {
        return new ArithmeticExpression($left, ArithmeticOperator::Add, $right);
    }

    #[NoDiscard]
    public static function subtract(Expression $left, Expression $right): ArithmeticExpression
    {
        return new ArithmeticExpression($left, ArithmeticOperator::Subtract, $right);
    }

    #[NoDiscard]
    public static function multiply(Expression $left, Expression $right): ArithmeticExpression
    {
        return new ArithmeticExpression($left, ArithmeticOperator::Multiply, $right);
    }

    #[NoDiscard]
    public static function divide(Expression $left, Expression $right): ArithmeticExpression
    {
        return new ArithmeticExpression($left, ArithmeticOperator::Divide, $right);
    }

    #[NoDiscard]
    public static function modulus(Expression $left, Expression $right): ArithmeticExpression
    {
        return new ArithmeticExpression($left, ArithmeticOperator::Modulus, $right);
    }

    #[NoDiscard]
    public static function abs(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('ABS(%s)', [$column]);
    }

    #[NoDiscard]
    public static function round(Expression|string $column, Expression|int|string $decimals): FunctionExpression
    {
        if (!$decimals instanceof Expression) {
            $decimals = new RawExpression('?', [$decimals]);
        }

        return new FunctionExpression('ROUND(%s, %s)', [$column, $decimals]);
    }

    #[NoDiscard]
    public static function concat(Expression ...$arguments): FunctionExpression
    {
        $sql = sprintf('CONCAT(%s)', implode(', ', array_map(static fn (mixed $x): string => '%s', $arguments)));

        return new FunctionExpression($sql, $arguments);
    }

    #[NoDiscard]
    public static function length(Expression|string $column): LengthExpression
    {
        return new LengthExpression($column);
    }

    #[NoDiscard]
    public static function lower(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('LOWER(%s)', [$column]);
    }

    #[NoDiscard]
    public static function replace(
        Expression|string $column,
        Expression|int|string $search,
        Expression|int|string $replacement,
    ): FunctionExpression {
        if (!$search instanceof Expression) {
            $search = new RawExpression('?', [$search]);
        }

        if (!$replacement instanceof Expression) {
            $replacement = new RawExpression('?', [$replacement]);
        }

        return new FunctionExpression('REPLACE(%s, %s, %s)', [$column, $search, $replacement]);
    }

    #[NoDiscard]
    public static function substring(
        Expression|string $column,
        Expression|int|string $start,
        Expression|int|string $length,
    ): SubstringExpression {
        if (!$start instanceof Expression) {
            $start = new RawExpression('?', [$start]);
        }

        if (!$length instanceof Expression) {
            $length = new RawExpression('?', [$length]);
        }

        return new SubstringExpression($column, $start, $length);
    }

    #[NoDiscard]
    public static function trim(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('TRIM(%s)', [$column]);
    }

    #[NoDiscard]
    public static function upper(Expression|string $column): FunctionExpression
    {
        return new FunctionExpression('UPPER(%s)', [$column]);
    }

    #[NoDiscard]
    public static function introspect(): Schema
    {
        $prefix = self::connection()->prefix();

        return self::connection()->adaptor()->introspectSchema()->withoutPrefix($prefix);
    }

    #[NoDiscard]
    public static function hasTable(string $table): bool
    {
        return self::connection()->adaptor()->hasTable($table);
    }

    public static function dropTableIfExists(string $table): void
    {
        $connection = self::connection();
        $name       = $connection->grammar()->quoteIdentifier($connection->prefix() . $table);

        if ($connection->driver() === Driver::Firebird) {
            if (self::hasTable(table: $table)) {
                $connection->exec('DROP TABLE ' . $name);
            }

            return;
        }

        $connection->exec('DROP TABLE IF EXISTS ' . $name);
    }

    #[NoDiscard]
    public static function hasColumn(string $table, string $column): bool
    {
        return self::connection()->adaptor()->hasColumn($table, $column);
    }

    public static function migrate(Schema $target, MigrationMode $mode, bool $execute): Sql
    {
        (new Validator())->validateSchema($target);

        $connection = self::connection();
        $prefix     = $connection->prefix();
        $source     = $connection->adaptor()->introspectSchema();
        $sql        = $connection->adaptor()
            ->migrate(source: $source, target: $target->withPrefix($prefix), mode: $mode);

        if (!$execute) {
            return $sql;
        }

        $statements = iterator_to_array($sql, false);

        if ($statements === []) {
            return $sql;
        }

        if ($connection->driver() === Driver::SQLite) {
            if ($connection->pdo()->inTransaction()) {
                throw new DatabaseException('Cannot execute a SQLite migration inside an existing transaction');
            }

            if ((int) $connection->queryOne('PRAGMA foreign_keys') !== 1) {
                throw new DatabaseException('SQLite migrations require foreign key enforcement to be enabled');
            }

            $connection->exec('PRAGMA foreign_keys = OFF');
        }

        try {
            $connection->grammar()->transactionDDL($connection, static function () use (
                $connection,
                $statements,
            ): void {
                foreach ($statements as $statement) {
                    $connection->exec($statement);
                }

                if (
                    $connection->driver() === Driver::SQLite
                    && $connection->queryAll('PRAGMA foreign_key_check') !== []
                ) {
                    throw new DatabaseException('SQLite migration would violate foreign key constraints');
                }
            });
        } finally {
            if ($connection->driver() === Driver::SQLite) {
                $connection->exec('PRAGMA foreign_keys = ON');

                if ((int) $connection->queryOne('PRAGMA foreign_keys') !== 1) {
                    throw new DatabaseException('Failed to restore SQLite foreign key enforcement after migration');
                }
            }
        }

        return $sql;
    }

    /**
     * SQL-Server requires IDENTITY_INSERT to be enabled when inserting values into
     * columns that have auto-increment behaviour.
     *
     * @param Closure(): void $callback
     */
    public static function identityInsert(string $table, Closure $callback): void
    {
        $connection = self::connection();

        $connection->grammar()->identityInsert($connection, $table, $callback);
    }

    #[NoDiscard]
    public static function float(string $name): FloatType
    {
        return new FloatType(name: $name);
    }

    /**
     * @param non-empty-list<string> $columns
     * @param non-empty-list<string> $foreign_columns
     */
    #[NoDiscard]
    public static function foreignKey(
        string $name,
        array $columns,
        string $foreign_table,
        array $foreign_columns,
    ): ForeignKey {
        return new ForeignKey(
            name: $name,
            columns: $columns,
            foreign_table: $foreign_table,
            foreign_columns: $foreign_columns,
        );
    }

    /**
     * @param non-empty-list<string> $columns
     */
    #[NoDiscard]
    public static function index(string $name, array $columns): Index
    {
        return new Index(
            name: $name,
            columns: $columns,
            unique: false,
        );
    }

    #[NoDiscard]
    public static function integer(string $name): IntegerType
    {
        return new IntegerType(name: $name);
    }

    /**
     * @param non-empty-list<string> $columns
     */
    #[NoDiscard]
    public static function primaryKey(array $columns): PrimaryKey
    {
        return new PrimaryKey(columns: $columns);
    }

    /**
     * @param list<Table> $tables
     */
    #[NoDiscard]
    public static function schema(array $tables = []): Schema
    {
        return new Schema(tables: $tables);
    }

    /**
     * @param list<ColumnInterface> $columns
     * @param list<Index>           $indexes
     * @param list<ForeignKey>      $foreign_keys
     */
    #[NoDiscard]
    public static function table(
        string $name,
        array $columns = [],
        PrimaryKey|null $primary_key = null,
        array $indexes = [],
        array $foreign_keys = [],
    ): Table {
        return new Table(
            name: $name,
            columns: $columns,
            primary_key: $primary_key,
            indexes: $indexes,
            foreign_keys: $foreign_keys,
        );
    }

    #[NoDiscard]
    public static function text(string $name): TextType
    {
        return new TextType(name: $name);
    }

    #[NoDiscard]
    public static function datetime(string $name): DatetimeType
    {
        return new DatetimeType(name: $name);
    }

    /**
     * @param non-empty-list<string> $columns
     */
    #[NoDiscard]
    public static function unique(string $name, array $columns): Index
    {
        return new Index(
            name: $name,
            columns: $columns,
            unique: true,
        );
    }

    #[NoDiscard]
    public static function varchar(string $name, int $length): VarcharType
    {
        return new VarcharType(name: $name, length: $length);
    }
}
