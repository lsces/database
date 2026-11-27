<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Grammar;

use Closure;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\ArithmeticOperator;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\QueryBuilder;
use NoDiscard;

/**
 * The contract for SQL grammar implementations.
 */
interface GrammarInterface
{
    #[NoDiscard]
    public function driver(): Driver;

    #[NoDiscard]
    public function supportsBatchInsert(): bool;

    #[NoDiscard]
    public function supportsReturning(): bool;

    /**
     * @param Closure(): void $callback
     */
    public function identityInsert(ConnectionInterface $connection, string $table, Closure $callback): void;

    /**
     * Execute DDL statements in a transaction where supported.
     * MySQL/MariaDB do not support transactional DDL, so the callback runs without a transaction.
     *
     * @param Closure(): void $callback
     */
    public function transactionDDL(ConnectionInterface $connection, Closure $callback): void;

    public function compileSelect(QueryBuilder $query): CompiledQuery;

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    public function compileInsert(QueryBuilder $query, array $values): CompiledQuery;

    /**
     * @param array<int, array<string, Expression|float|int|string|null>> $rows
     */
    #[NoDiscard]
    public function compileInsertBatch(QueryBuilder $query, array $rows): CompiledQuery;

    /**
     * @param list<string> $columns
     */
    #[NoDiscard]
    public function compileInsertFrom(QueryBuilder $query, array $columns, QueryBuilder $select): CompiledQuery;

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    public function compileInsertGetId(QueryBuilder $query, array $values, string $id_column): CompiledQuery;

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    public function compileUpdate(QueryBuilder $query, array $values): CompiledQuery;

    #[NoDiscard]
    public function compileDelete(QueryBuilder $query): CompiledQuery;

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null> $update_values
     */
    #[NoDiscard]
    public function compileInsertOrUpdate(
        QueryBuilder $query,
        array $key_values,
        array $insert_values,
        array $update_values,
    ): CompiledQuery;

    #[NoDiscard]
    public function compileExists(QueryBuilder $query): CompiledQuery;

    #[NoDiscard]
    public function compileCount(QueryBuilder $query, string $column): CompiledQuery;

    #[NoDiscard]
    public function compileCountDistinct(QueryBuilder $query, string $column): CompiledQuery;

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    public function compileNestedWhereGroup(QueryBuilder $query, array &$bindings, array $aliases = []): string;

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    public function compileNestedHavingGroup(QueryBuilder $query, array &$bindings, array $aliases = []): string;

    /**
     * Wrap an identifier (column, table.column, or column AS alias).
     *
     * @param list<string> $aliases Table aliases that should not be prefixed
     */
    #[NoDiscard]
    public function wrapColumn(string $identifier, array $aliases = []): string;

    /**
     * Wrap a table name (with optional prefix and AS alias).
     *
     * @param list<string> $aliases Table aliases/CTE names that should not be prefixed
     */
    #[NoDiscard]
    public function wrapTable(string $table, array $aliases = []): string;

    /**
     * @param array<int, string> $parts
     */
    #[NoDiscard]
    public function compileConcat(array $parts): string;

    /**
     * The CONCAT(a, b, ...) function (as used by DB::concat()), or its equivalent where the database has no such function.
     *
     * @param array<int, string> $parts
     */
    #[NoDiscard]
    public function compileConcatFunction(array $parts): string;

    /**
     * @param array<int, string> $parts
     */
    #[NoDiscard]
    public function compileGreatest(array $parts): string;

    /**
     * @param array<int, string> $parts
     */
    #[NoDiscard]
    public function compileLeast(array $parts): string;

    #[NoDiscard]
    public function compileGroupConcat(string $column, string $separator = ','): string;

    #[NoDiscard]
    public function compileLength(string $column): string;

    #[NoDiscard]
    public function compileArithmetic(string $left, ArithmeticOperator $operator, string $right): string;

    #[NoDiscard]
    public function compileArithmeticOperand(string $sql, float|int $value): string;

    #[NoDiscard]
    public function compileModulus(string $left, string $right): string;

    #[NoDiscard]
    public function compileCaseLiteral(float|int|string $value): string;

    #[NoDiscard]
    public function compileSubstring(string $column, string $start, string $length): string;

    /**
     * Compile a regular-expression predicate.
     * Throws UnsupportedFeatureException on engines without portable regex support.
     */
    #[NoDiscard]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string;

    /**
     * Compile a LIKE predicate.
     */
    #[NoDiscard]
    public function compileLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string;

    /**
     * Compile a NOT LIKE predicate.
     */
    #[NoDiscard]
    public function compileNotLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string;

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function compileLimit(QueryBuilder $query, array &$bindings): string;

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function compileOffset(QueryBuilder $query, array &$bindings): string;

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function compileOffsetAndLimit(QueryBuilder $query, array &$bindings): string;

    #[NoDiscard]
    public function quoteIdentifier(string $value): string;
}
