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
use Fisharebest\Database\Exceptions\UnsupportedFeatureException;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\QueryBuilder;
use LogicException;
use NoDiscard;
use Override;

/**
 * SQL Server grammar — bracket quoting, OFFSET/FETCH, MERGE, OUTPUT.
 */
final readonly class SqlServerGrammar extends AbstractSqlGrammar
{
    #[NoDiscard]
    #[Override]
    public function compileArithmeticOperand(string $sql, float|int $value): string
    {
        return sprintf('CAST(%s AS %s)', $sql, is_int($value) ? 'BIGINT' : 'FLOAT');
    }

    #[NoDiscard]
    #[Override]
    public function compileModulus(string $left, string $right): string
    {
        return sprintf('(%s %% %s)', $left, $right);
    }

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null> $update_values
     */
    #[NoDiscard]
    #[Override]
    public function compileInsertOrUpdate(
        QueryBuilder $query,
        array $key_values,
        array $insert_values,
        array $update_values,
    ): CompiledQuery {
        $compiled = $this->compileMergeInsertOrUpdate(
            $query,
            $key_values,
            $insert_values,
            $update_values,
            '(SELECT 1 AS marker) AS source',
            ' WITH (HOLDLOCK)',
        );

        return new CompiledQuery($compiled->sql . ';', $compiled->bindings);
    }

    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::SqlServer;
    }

    #[NoDiscard]
    #[Override]
    public function compileDelete(QueryBuilder $query): CompiledQuery
    {
        $limit = $query->getLimit();
        if ($limit === null) {
            return parent::compileDelete($query);
        }

        return $this->compileDeleteWithTop($query, $limit);
    }

    #[NoDiscard]
    #[Override]
    protected function compileLock(QueryBuilder $query): string
    {
        if ($query->getFromSub() !== null) {
            throw new UnsupportedFeatureException(
                feature: 'forUpdate() on a derived table',
                driver: $this->driver(),
            );
        }

        return '';
    }

    #[NoDiscard]
    #[Override]
    protected function compileTableLock(): string
    {
        return 'WITH (UPDLOCK, ROWLOCK)';
    }

    #[NoDiscard]
    #[Override]
    public function quoteIdentifier(string $value): string
    {
        return sprintf('[%s]', str_replace(']', ']]', $value));
    }

    /**
     * @param array<int, string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileConcat(array $parts): string
    {
        return sprintf('CONCAT(%s)', implode(', ', $parts));
    }

    #[NoDiscard]
    #[Override]
    public function compileLength(string $column): string
    {
        return sprintf("(LEN(CAST(%s AS NVARCHAR(MAX)) COLLATE Latin1_General_100_CI_AS_SC + N'.') - 1)", $column);
    }

    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        throw new UnsupportedFeatureException('REGEXP', $this->driver());
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    protected function compileSelectTop(QueryBuilder $query, array &$bindings): string
    {
        $limit = $query->getLimit();
        if ($limit === null || ($query->getOffset() !== null && $query->getOffset() !== 0)) {
            return '';
        }

        if ($query->getUnions() !== []) {
            if ($query->getOrders() === []) {
                throw new LogicException('LIMIT on a UNION requires ORDER BY on SQL Server.');
            }

            return '';
        }

        $bindings[] = $limit;

        return 'TOP (?)';
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileLimit(QueryBuilder $query, array &$bindings): string
    {
        $limit = $query->getLimit();
        if ($limit === null) {
            return '';
        }

        if (($query->getOffset() === null || $query->getOffset() === 0) && $query->getUnions() === []) {
            return '';
        }

        $bindings[] = $limit;

        return 'FETCH NEXT ? ROWS ONLY';
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileOffset(QueryBuilder $query, array &$bindings): string
    {
        if ($query->getLimit() === null && ($query->getOffset() === null || $query->getOffset() === 0)) {
            return '';
        }

        if (($query->getOffset() === null || $query->getOffset() === 0) && $query->getUnions() === []) {
            return '';
        }

        $bindings[] = $query->getOffset() ?? 0;

        return 'OFFSET ? ROWS';
    }

    #[NoDiscard]
    #[Override]
    public function compileOffsetAndLimit(QueryBuilder $query, array &$bindings): string
    {
        $parts = array_filter([
            $this->compileOffset($query, $bindings),
            $this->compileLimit($query, $bindings),
        ], static fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    #[NoDiscard]
    #[Override]
    public function compileExists(QueryBuilder $query): CompiledQuery
    {
        $select = $this->compileSelect($query);

        return new CompiledQuery(
            sprintf('SELECT CASE WHEN EXISTS (%s) THEN 1 ELSE 0 END', $select->sql),
            $select->bindings,
        );
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    #[Override]
    public function compileInsertGetId(QueryBuilder $query, array $values, string $id_column): CompiledQuery
    {
        $table   = $this->wrapTable($this->fromTable($query));
        $aliases = $query->getAliases();

        if ($values === []) {
            return new CompiledQuery(
                sprintf(
                    'INSERT INTO %s OUTPUT INSERTED.%s DEFAULT VALUES',
                    $table,
                    $this->wrapColumn($id_column, $aliases),
                )
            );
        }

        $columns      = array_keys($values);
        $column_list  = implode(', ', array_map(fn (string $col) => $this->wrapColumn($col, $aliases), $columns));
        $bindings     = [];
        $placeholders = $this->compileInsertValues($values, $bindings, $aliases);

        return new CompiledQuery(
            sprintf(
                'INSERT INTO %s (%s) OUTPUT INSERTED.%s VALUES (%s)',
                $table,
                $column_list,
                $this->wrapColumn($id_column, $aliases),
                $placeholders,
            ),
            $bindings,
        );
    }

    /**
     * @param Closure(): void $callback
     */
    #[Override]
    public function identityInsert(ConnectionInterface $connection, string $table, Closure $callback): void
    {
        $quoted_table = $this->wrapTable($table);

        $connection->exec(sprintf('SET IDENTITY_INSERT %s ON', $quoted_table));

        try {
            $callback();
        } finally {
            $connection->exec(sprintf('SET IDENTITY_INSERT %s OFF', $quoted_table));
        }
    }
}
