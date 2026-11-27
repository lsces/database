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
use Fisharebest\Database\Query\Clauses\ColumnJoinCondition;
use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\Clauses\UnionClause;
use Fisharebest\Database\Query\Clauses\ValueJoinCondition;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\HavingClauses\HavingClause;
use Fisharebest\Database\Query\Ordinal;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;
use SortDirection;
use Throwable;

use function array_map;
use function sprintf;

/**
 * Base grammar — generates standard SQL (SQL:2016).
 * Engine subclasses override only where their dialect diverges.
 */
abstract readonly class AbstractSqlGrammar implements GrammarInterface
{
    private const string UPDATE_TABLE = "\0update:";

    public function __construct(
        protected string $prefix = '',
    ) {
    }

    #[NoDiscard]
    #[Override]
    abstract public function driver(): Driver;

    #[NoDiscard]
    #[Override]
    public function supportsBatchInsert(): bool
    {
        return true;
    }

    #[NoDiscard]
    #[Override]
    public function supportsReturning(): bool
    {
        return true;
    }

    /**
     * @param Closure(): void $callback
     */
    #[Override]
    public function identityInsert(ConnectionInterface $connection, string $table, Closure $callback): void
    {
        $callback();
    }

    /**
     * @param Closure(): void $callback
     */
    #[Override]
    public function transactionDDL(ConnectionInterface $connection, Closure $callback): void
    {
        $connection->beginTransaction();

        try {
            $callback();
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    #[Override]
    public function compileSelect(QueryBuilder $query): CompiledQuery
    {
        return $this->compileSelectWithAliases($query, []);
    }

    /**
     * @param list<string> $extra_aliases Additional aliases (e.g. CTE names) to merge
     *                                    with the query's own aliases.
     */
    private function compileSelectWithAliases(QueryBuilder $query, array $extra_aliases): CompiledQuery
    {
        if ($query->getOrders() === [] && $query->getOffset() !== null && $query->getOffset() !== 0) {
            throw new LogicException('OFFSET requires ORDER BY');
        }

        $aliases  = [...$query->getAliases(), ...$extra_aliases];
        $bindings = [];

        $sql = array_filter([
            $this->compileCtes($query, $bindings),
            'SELECT',
            $query->isDistinct() ? 'DISTINCT' : '',
            $this->compileSelectTop($query, $bindings),
            $this->compileColumns($query, $bindings, $aliases),
            $this->compileFrom($query, $bindings, $aliases),
            $this->compileJoins($query, $bindings, $aliases),
            $this->compileWheres($query, $bindings, $aliases),
            $this->compileGroups($query, $bindings, $aliases),
            $this->compileHavings($query, $bindings, $aliases),
            $this->compileUnions($query, $bindings, $extra_aliases),
            $this->compileOrders($query, $bindings, $aliases),
            $this->compileOffsetAndLimit($query, $bindings),
            $query->isForUpdate() ? $this->compileLock($query) : '',
        ], static fn (string $part): bool => $part !== '');

        return new CompiledQuery(implode(' ', $sql), $bindings);
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    protected function compileSelectTop(QueryBuilder $query, array &$bindings): string
    {
        return '';
    }

    #[NoDiscard]
    protected function compileLock(QueryBuilder $query): string
    {
        return 'FOR UPDATE';
    }

    #[NoDiscard]
    protected function compileTableLock(): string
    {
        return '';
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    #[Override]
    public function compileInsert(QueryBuilder $query, array $values): CompiledQuery
    {
        $table = $this->wrapTable($this->fromTable($query));

        if ($values === []) {
            return new CompiledQuery(sprintf('INSERT INTO %s DEFAULT VALUES', $table));
        }

        $aliases      = $query->getAliases();
        $columns      = array_keys($values);
        $column_list  = implode(', ', array_map(fn (string $col) => $this->wrapColumn($col, $aliases), $columns));
        $bindings     = [];
        $placeholders = $this->compileInsertValues($values, $bindings, $aliases);

        return new CompiledQuery(
            sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, $column_list, $placeholders),
            $bindings,
        );
    }

    /**
     * @param array<int, array<string, Expression|float|int|string|null>> $rows
     */
    #[NoDiscard]
    #[Override]
    public function compileInsertBatch(QueryBuilder $query, array $rows): CompiledQuery
    {
        if ($rows === []) {
            return new CompiledQuery('');
        }

        $table       = $this->wrapTable($this->fromTable($query));
        $aliases     = $query->getAliases();
        $columns     = array_keys($rows[0]);
        $column_list = implode(', ', array_map(fn (string $col) => $this->wrapColumn($col, $aliases), $columns));
        $bindings    = [];
        $row_values  = [];
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $values[] = $row[$column] ?? null;
            }

            $row_values[] = '(' . $this->compileInsertValues($values, $bindings, $aliases) . ')';
        }

        return new CompiledQuery(
            sprintf('INSERT INTO %s (%s) VALUES %s', $table, $column_list, implode(', ', $row_values)),
            $bindings,
        );
    }

    /**
     * @param array<array-key,Expression|float|int|string|null> $values
     * @param list<float|int|string|null> $bindings
     * @param list<string> $aliases
     */
    #[NoDiscard]
    protected function compileInsertValues(array $values, array &$bindings, array $aliases): string
    {
        $placeholders = [];
        foreach ($values as $value) {
            if ($value instanceof Expression) {
                $placeholders[] = $value->compile($this, $aliases);
                $bindings = [...$bindings, ...$value->getBindings()];
            } else {
                $placeholders[] = '?';
                $bindings[] = $value;
            }
        }

        return implode(', ', $placeholders);
    }

    /**
     * @param list<string> $columns
     */
    #[NoDiscard]
    #[Override]
    public function compileInsertFrom(QueryBuilder $query, array $columns, QueryBuilder $select): CompiledQuery
    {
        if ($columns === []) {
            throw new InvalidArgumentException('INSERT FROM SELECT requires target columns');
        }

        $table       = $this->wrapTable($this->fromTable($query));
        $aliases     = $query->getAliases();
        $column_list = implode(', ', array_map(fn (string $col) => $this->wrapColumn($col, $aliases), $columns));
        $compiled    = $this->compileSelect($select);

        return new CompiledQuery(
            sprintf('INSERT INTO %s (%s) %s', $table, $column_list, $compiled->sql),
            $compiled->bindings,
        );
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    #[Override]
    public function compileInsertGetId(QueryBuilder $query, array $values, string $id_column): CompiledQuery
    {
        $insert = $this->compileInsert($query, $values);

        if ($this->supportsReturning()) {
            return new CompiledQuery(
                sprintf('%s RETURNING %s', $insert->sql, $this->wrapColumn($id_column, $query->getAliases())),
                $insert->bindings,
            );
        }

        return $insert;
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    #[Override]
    public function compileUpdate(QueryBuilder $query, array $values): CompiledQuery
    {
        $bindings = [];
        $aliases  = $query->getAliases();
        $table    = $this->wrapTable($this->fromTable($query));

        $set_clauses = $this->compileAssignments($query, $values, $bindings, $aliases);

        $sql = sprintf('UPDATE %s SET %s', $table, $set_clauses);

        $where = $this->compileWheres($query, $bindings, $aliases);
        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        return new CompiledQuery($sql, $bindings);
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     * @param list<float|int|string|null> $bindings
     * @param list<string> $aliases
     */
    private function compileAssignments(
        QueryBuilder $query,
        array $values,
        array &$bindings,
        array $aliases,
    ): string {
        $set_clauses = [];
        foreach ($values as $column => $value) {
            if ($value instanceof Expression) {
                $set_clauses[] = sprintf(
                    '%s = %s',
                    $this->wrapColumn($column, $query->getAliases()),
                    $value->compile($this, $aliases),
                );
                $bindings = [...$bindings, ...$value->getBindings()];
            } else {
                $set_clauses[] = sprintf('%s = ?', $this->wrapColumn($column, $query->getAliases()));
                $bindings[]    = $value;
            }
        }

        return implode(', ', $set_clauses);
    }

    #[NoDiscard]
    #[Override]
    public function compileDelete(QueryBuilder $query): CompiledQuery
    {
        $bindings = [];
        $aliases  = $query->getAliases();
        $table    = $this->wrapTable($this->fromTable($query));

        $sql = sprintf('DELETE FROM %s', $table);

        $where = $this->compileWheres($query, $bindings, $aliases);
        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        return new CompiledQuery($sql, $bindings);
    }

    #[NoDiscard]
    protected function compileDeleteWithTop(QueryBuilder $query, int $limit): CompiledQuery
    {
        $bindings = [$limit];
        $table    = $this->wrapTable($this->fromTable($query));
        $where    = $this->compileWheres($query, $bindings, $query->getAliases());
        $sql      = sprintf('DELETE TOP (?) FROM %s', $table);

        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        return new CompiledQuery($sql, $bindings);
    }

    #[NoDiscard]
    protected function compileDeleteWithRowId(QueryBuilder $query, string $row_id, int $limit): CompiledQuery
    {
        $bindings = [];
        $table    = $this->wrapTable($this->fromTable($query));
        $where    = $this->compileWheres($query, $bindings, $query->getAliases());
        $sql      = sprintf('DELETE FROM %s WHERE %s IN (SELECT %s FROM %s', $table, $row_id, $row_id, $table);

        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        $bindings[] = $limit;

        return new CompiledQuery($sql . ' LIMIT ?)', $bindings);
    }

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null> $update_values
     */
    protected function compileMergeInsertOrUpdate(
        QueryBuilder $query,
        array $key_values,
        array $insert_values,
        array $update_values,
        string $source,
        string $table_hint = '',
    ): CompiledQuery {
        $this->validateInsertOrUpdate($query, $key_values, $insert_values, $update_values);
        $table = $this->fromTable($query);
        $bindings = [];
        $on_conditions = [];

        foreach ($key_values as $column => $value) {
            $on_conditions[] = sprintf('%s = ?', $this->wrapColumn($table . '.' . $column));
            $bindings[] = $value;
        }

        $assignments = $this->compileAssignments(
            $query,
            $update_values,
            $bindings,
            [self::UPDATE_TABLE . $table],
        );
        $values = [...$key_values, ...$insert_values];
        $columns = implode(', ', array_map($this->quoteIdentifier(...), array_keys($values)));
        $insert_bindings = [];
        $placeholders = $this->compileInsertValues($values, $insert_bindings, $query->getAliases());

        $sql = sprintf(
            'MERGE INTO %s%s USING %s ON %s'
            . ' WHEN MATCHED THEN UPDATE SET %s'
            . ' WHEN NOT MATCHED THEN INSERT (%s) VALUES (%s)',
            $this->wrapTable($table),
            $table_hint,
            $source,
            implode(' AND ', $on_conditions),
            $assignments,
            $columns,
            $placeholders,
        );

        return new CompiledQuery($sql, [...$bindings, ...$insert_bindings]);
    }

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null> $update_values
     */
    protected function compileConflictInsertOrUpdate(
        QueryBuilder $query,
        array $key_values,
        array $insert_values,
        array $update_values,
        bool $target_conflict = true,
    ): CompiledQuery {
        $this->validateInsertOrUpdate($query, $key_values, $insert_values, $update_values);
        $insert = $this->compileInsert($query, [...$key_values, ...$insert_values]);
        $bindings = $insert->bindings;
        $assignments = $this->compileAssignments(
            $query,
            $update_values,
            $bindings,
            [self::UPDATE_TABLE . $this->fromTable($query)],
        );

        if ($target_conflict) {
            $conflict_list = implode(', ', array_map($this->quoteIdentifier(...), array_keys($key_values)));
            $sql = sprintf('%s ON CONFLICT (%s) DO UPDATE SET %s', $insert->sql, $conflict_list, $assignments);
        } else {
            $sql = sprintf('%s ON DUPLICATE KEY UPDATE %s', $insert->sql, $assignments);
        }

        return new CompiledQuery($sql, $bindings);
    }

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null> $update_values
     */
    private function validateInsertOrUpdate(
        QueryBuilder $query,
        array $key_values,
        array $insert_values,
        array $update_values,
    ): void {
        if ($key_values === [] || $insert_values === [] || $update_values === []) {
            throw new InvalidArgumentException('Key, insert and update values must not be empty.');
        }

        foreach ([$key_values, $insert_values, $update_values] as $values) {
            $names = [];
            foreach (array_keys($values) as $column) {
                if (!is_string($column) || trim($column) === '' || str_contains($column, '.') || $column === '*') {
                    throw new InvalidArgumentException('Values must be keyed by unqualified column names.');
                }
                [, $alias] = $this->splitAlias($column);
                if ($alias !== '') {
                    throw new InvalidArgumentException('Value column names must not contain aliases.');
                }
                $name = strtolower($column);
                if (isset($names[$name])) {
                    throw new InvalidArgumentException('Value column names must be unique ignoring case.');
                }
                $names[$name] = true;
            }
        }

        $insert_columns = array_map(strtolower(...), array_keys($insert_values));
        $update_columns = array_map(strtolower(...), array_keys($update_values));
        foreach ($key_values as $column => $value) {
            if ($value === null) {
                throw new InvalidArgumentException('Matching key values must not be null.');
            }
            $name = strtolower($column);
            if (in_array($name, $insert_columns, true) || in_array($name, $update_columns, true)) {
                throw new InvalidArgumentException('Matching key columns must not appear in insert or update values.');
            }
        }

        [, $alias] = $this->splitAlias($this->fromTable($query));
        if (
            trim($this->fromTable($query)) === '' || $alias !== ''
            || $query->getFromSub() !== null || $query->getJoins() !== []
            || $query->getWheres() !== [] || $query->getGroups() !== [] || $query->getHavings() !== []
            || $query->getOrders() !== [] || $query->getLimit() !== null || $query->getOffset() !== null
            || $query->getUnions() !== [] || $query->getCtes() !== [] || $query->isForUpdate()
            || $query->isDistinct() || $query->getColumns() !== []
        ) {
            throw new InvalidArgumentException('insertOrUpdate() requires an unaliased table without query clauses.');
        }
    }

    #[NoDiscard]
    #[Override]
    public function compileExists(QueryBuilder $query): CompiledQuery
    {
        $select = $this->compileSelect($query);

        return new CompiledQuery(
            sprintf('SELECT EXISTS (%s)', $select->sql),
            $select->bindings,
        );
    }

    #[NoDiscard]
    #[Override]
    public function compileCount(QueryBuilder $query, string $column): CompiledQuery
    {
        $aliases  = $query->getAliases();
        $bindings = [];

        $sql = array_filter([
            $this->compileCtes($query, $bindings),
            sprintf('SELECT COUNT(%s)', $this->wrapColumn($column, $aliases)),
            $this->compileFrom($query, $bindings, $aliases),
            $this->compileJoins($query, $bindings, $aliases),
            $this->compileWheres($query, $bindings, $aliases),
            $this->compileGroups($query, $bindings, $aliases),
            $this->compileHavings($query, $bindings, $aliases),
        ], static fn (string $part): bool => $part !== '');

        return new CompiledQuery(implode(' ', $sql), $bindings);
    }

    #[NoDiscard]
    #[Override]
    public function compileCountDistinct(QueryBuilder $query, string $column): CompiledQuery
    {
        $aliases  = $query->getAliases();
        $bindings = [];

        $sql = array_filter([
            $this->compileCtes($query, $bindings),
            sprintf('SELECT COUNT(DISTINCT %s)', $this->wrapColumn($column, $aliases)),
            $this->compileFrom($query, $bindings, $aliases),
            $this->compileJoins($query, $bindings, $aliases),
            $this->compileWheres($query, $bindings, $aliases),
            $this->compileGroups($query, $bindings, $aliases),
            $this->compileHavings($query, $bindings, $aliases),
        ], static fn (string $part): bool => $part !== '');

        return new CompiledQuery(implode(' ', $sql), $bindings);
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    private function compileCtes(QueryBuilder $query, array &$bindings): string
    {
        $ctes = $query->getCtes();
        if ($ctes === []) {
            return '';
        }

        $aliases       = $query->getAliases();
        $parts         = [];
        $has_recursive = false;

        foreach ($ctes as $cte) {
            if ($cte->recursive) {
                $has_recursive = true;
            }

            $column_list = '';

            if ($cte->columns !== null) {
                $column_list = sprintf(
                    ' (%s)',
                    implode(', ', array_map(fn (string $col) => $this->wrapColumn($col, $aliases), $cte->columns)),
                );
            }

            // Compile the CTE body with the parent query's aliases so that
            // references to CTE names inside the body are not prefixed.
            if ($cte->query instanceof QueryBuilder) {
                $compiled = $this->compileSelectWithAliases($cte->query, $aliases);
                $cte_sql  = $compiled->sql;
                $bindings = array_merge($bindings, $compiled->bindings);
            } else {
                $cte_sql  = $cte->query->toSql();
                $bindings = array_merge($bindings, $cte->query->getBindings());
            }

            $parts[] = sprintf('%s%s AS (%s)', $this->wrapTable($cte->name, $aliases), $column_list, $cte_sql);
        }

        $keyword = $has_recursive ? 'WITH RECURSIVE' : 'WITH';

        return sprintf('%s %s', $keyword, implode(', ', $parts));
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileColumns(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $columns = $query->getColumns();
        if ($columns === []) {
            throw new LogicException('No columns selected. Call select() before compiling a query.');
        }

        $parts = [];
        foreach ($columns as $column) {
            if ($column instanceof Expression) {
                $parts[]  = $this->compileSelectColumn($column, $aliases);
                $bindings = array_merge($bindings, $column->getBindings());
            } else {
                $parts[] = $this->wrapColumn($column, $aliases);
            }
        }

        return implode(', ', $parts);
    }

    /**
     * Compile one expression in the SELECT list.  Drivers that cannot infer the type of a bare bound parameter there
     * (e.g. Firebird: "SELECT ? AS x") can override this.
     *
     * @param list<string> $aliases
     */
    #[NoDiscard]
    protected function compileSelectColumn(Expression $column, array $aliases): string
    {
        return $column->compile($this, $aliases);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileFrom(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $from     = $query->getFrom();
        $from_sub = $query->getFromSub();
        if ($from === null && $from_sub === null) {
            return '';
        }

        if ($from_sub !== null) {
            $sub_sql  = $from_sub->query->toSql();
            $bindings = array_merge($bindings, $from_sub->query->getBindings());

            return sprintf('FROM (%s) AS %s', $sub_sql, $this->quoteIdentifier($from_sub->alias));
        }

        $table = $this->wrapTable($this->fromTable($query), $aliases);
        $lock  = $query->isForUpdate() ? $this->compileTableLock() : '';

        return rtrim(sprintf('FROM %s %s', $table, $lock));
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileJoins(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $joins = $query->getJoins();
        $parts = [];

        foreach ($joins as $join) {
            $table = $this->wrapTable($join->table, $aliases);
            $lock  = $query->isForUpdate() ? $this->compileTableLock() : '';
            $table = rtrim(sprintf('%s %s', $table, $lock));

            if ($join->conditions === []) {
                $parts[] = sprintf('CROSS JOIN %s', $table);
            } else {
                $conditions = [];
                foreach ($join->conditions as $condition) {
                    if ($condition instanceof ValueJoinCondition) {
                        $conditions[] = sprintf('%s = ?', $this->wrapColumn($condition->left, $aliases));
                        $bindings[]   = $condition->value->value;
                    } elseif ($condition instanceof ColumnJoinCondition) {
                        $conditions[] = sprintf(
                            '%s = %s',
                            $this->wrapColumn($condition->left, $aliases),
                            $this->wrapColumn($condition->right, $aliases),
                        );
                    } else {
                        throw new InvalidArgumentException('Invalid JOIN condition');
                    }
                }

                $parts[] = sprintf('%s JOIN %s ON %s', $join->type->value, $table, implode(' AND ', $conditions));
            }
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileWheres(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $clauses = $this->compileWhereClauses($query, $bindings, $aliases);
        if ($clauses === '') {
            return '';
        }

        return sprintf('WHERE %s', $clauses);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compileNestedWhereGroup(QueryBuilder $query, array &$bindings, array $aliases = []): string
    {
        $nested_bindings = [];
        $where_sql       = $this->compileWhereClauses($query, $nested_bindings, $aliases);
        $bindings        = array_merge($bindings, $nested_bindings);

        return $where_sql;
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileWhereClauses(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $wheres  = $query->getWheres();
        $clauses = [];

        foreach ($wheres as $i => $where) {
            if (!$where instanceof WhereClause) {
                throw new InvalidArgumentException('Invalid WHERE clause');
            }

            $sql = $where->toSql($this, $bindings, $aliases);

            $connector = $i === 0 ? '' : $where->boolean()->value . ' ';
            $clauses[] = $connector . $sql;
        }

        return implode(' ', $clauses);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileGroups(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $groups = $query->getGroups();
        if ($groups === []) {
            return '';
        }

        $parts = [];
        foreach ($groups as $group) {
            $parts[] = $this->compileGroup($group, $bindings, $aliases);
        }

        return sprintf('GROUP BY %s', implode(', ', $parts));
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileGroup(Expression|string $group, array &$bindings, array $aliases): string
    {
        if ($group instanceof Expression) {
            $bindings = array_merge($bindings, $group->getBindings());

            return $group->compile($this, $aliases);
        }

        return $this->wrapColumn($group, $aliases);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileHavings(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $clauses = $this->compileHavingClauses($query, $bindings, $aliases);
        if ($clauses === '') {
            return '';
        }

        return sprintf('HAVING %s', $clauses);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compileNestedHavingGroup(QueryBuilder $query, array &$bindings, array $aliases = []): string
    {
        $nested_bindings = [];
        $having_sql      = $this->compileHavingClauses($query, $nested_bindings, $aliases);
        $bindings        = array_merge($bindings, $nested_bindings);

        return $having_sql;
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    private function compileHavingClauses(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $havings = $query->getHavings();
        $clauses = [];

        foreach ($havings as $i => $having) {
            if (!$having instanceof HavingClause) {
                throw new InvalidArgumentException('Invalid HAVING clause');
            }

            $sql = $having->toSql($this, $bindings, $aliases);

            $connector = $i === 0 ? '' : $having->boolean()->value . ' ';
            $clauses[] = $connector . $sql;
        }

        return implode(' ', $clauses);
    }

    #[NoDiscard]
    protected function compileOrderDirection(SortDirection $direction): string
    {
        return match ($direction) {
            SortDirection::Ascending => 'ASC',
            SortDirection::Descending => 'DESC',
        };
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    protected function compileOrders(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        $orders = $query->getOrders();
        if ($orders === []) {
            return '';
        }

        $parts = [];
        foreach ($orders as $order) {
            if (!$order instanceof ColumnOrderClause) {
                throw new InvalidArgumentException('Invalid ORDER clause');
            }

            $column = match (true) {
                $order->column instanceof Ordinal => (string) $order->column->position,
                $order->column instanceof Expression => $order->column->compile($this, $aliases),
                default => $this->wrapColumn($order->column, $aliases),
            };
            if ($order->column instanceof Expression) {
                $bindings = array_merge($bindings, $order->column->getBindings());
            }
            $parts[] = sprintf('%s %s', $column, $this->compileOrderDirection($order->direction));
        }

        return sprintf('ORDER BY %s', implode(', ', $parts));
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

        $bindings[] = $limit;

        return 'LIMIT ?';
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileOffset(QueryBuilder $query, array &$bindings): string
    {
        $offset = $query->getOffset();
        if ($offset === null || $offset === 0) {
            return '';
        }

        $bindings[] = $offset;

        return 'OFFSET ?';
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileOffsetAndLimit(QueryBuilder $query, array &$bindings): string
    {
        $parts = array_filter([
            $this->compileLimit($query, $bindings),
            $this->compileOffset($query, $bindings),
        ], static fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    /**
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $extra_aliases
     */
    private function compileUnions(QueryBuilder $query, array &$bindings, array $extra_aliases = []): string
    {
        $unions = $query->getUnions();
        $parts  = [];
        foreach ($unions as $union) {
            if (!$union instanceof UnionClause) {
                throw new InvalidArgumentException('Invalid UNION clause');
            }
            if ($extra_aliases !== [] && $union->query instanceof QueryBuilder) {
                $compiled = $this->compileSelectWithAliases($union->query, $extra_aliases);
                $sub_sql  = $compiled->sql;
                $bindings = array_merge($bindings, $compiled->bindings);
            } else {
                $sub_sql  = $union->query->toSql();
                $bindings = array_merge($bindings, $union->query->getBindings());
            }
            $parts[] = sprintf('%s %s', $union->type->value, $sub_sql);
        }

        return implode(' ', $parts);
    }

    #[NoDiscard]
    #[Override]
    public function wrapColumn(string $identifier, array $aliases = []): string
    {
        if ($identifier === '*') {
            return '*';
        }

        [$column, $alias] = $this->splitAlias($identifier);

        // Handle "table.column" — prepend table prefix (unless it's an alias), then quote each part.
        $dot = strpos($column, '.');

        if ($dot !== false) {
            $table_name = substr($column, 0, $dot);
            $col        = substr($column, $dot + 1);
            $table      = in_array($table_name, $aliases, true) ? $table_name : $this->prefix . $table_name;

            if ($col === '*') {
                return sprintf('%s.*', $this->quoteIdentifier($table));
            }

            return sprintf('%s.%s%s', $this->quoteIdentifier($table), $this->quoteIdentifier($col), $alias);
        }

        foreach ($aliases as $scope) {
            if (str_starts_with($scope, self::UPDATE_TABLE)) {
                $table = substr($scope, strlen(self::UPDATE_TABLE));

                return sprintf(
                    '%s.%s%s',
                    $this->quoteIdentifier($this->prefix . $table),
                    $this->quoteIdentifier($column),
                    $alias,
                );
            }
        }

        return sprintf('%s%s', $this->quoteIdentifier($column), $alias);
    }

    #[NoDiscard]
    #[Override]
    public function wrapTable(string $table, array $aliases = []): string
    {
        [$name, $alias] = $this->splitAlias($table);

        $prefix = in_array($name, $aliases, true) ? '' : $this->prefix;

        return sprintf('%s%s', $this->quoteIdentifier($prefix . $name), $alias);
    }

    /**
     * Split "expression AS alias" into the expression and a formatted alias suffix.
     *
     * @return array{string, string} [name, alias_suffix]
     */
    private function splitAlias(string $expression): array
    {
        if (preg_match('/(.+)\s+as\s+(.+)/i', $expression, $matches) === 1) {
            return [$matches[1], sprintf(' AS %s', $this->quoteIdentifier($matches[2]))];
        }

        return [$expression, ''];
    }

    #[NoDiscard]
    #[Override]
    public function quoteIdentifier(string $value): string
    {
        return sprintf('"%s"', str_replace('"', '""', $value));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileConcat(array $parts): string
    {
        return sprintf('(%s)', implode(' || ', $parts));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileConcatFunction(array $parts): string
    {
        return sprintf('CONCAT(%s)', implode(', ', $parts));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileGreatest(array $parts): string
    {
        return sprintf('GREATEST(%s)', implode(', ', $parts));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileLeast(array $parts): string
    {
        return sprintf('LEAST(%s)', implode(', ', $parts));
    }

    protected function fromTable(QueryBuilder $query): string
    {
        $from = $query->getFrom();

        if ($from === null) {
            throw new InvalidArgumentException('Missing FROM table');
        }

        return $from;
    }

    #[NoDiscard]
    #[Override]
    public function compileGroupConcat(string $column, string $separator = ','): string
    {
        return sprintf("STRING_AGG(%s, '%s')", $column, str_replace("'", "''", $separator));
    }

    #[NoDiscard]
    #[Override]
    public function compileLength(string $column): string
    {
        return sprintf('CHAR_LENGTH(%s)', $column);
    }

    #[NoDiscard]
    #[Override]
    public function compileArithmetic(string $left, ArithmeticOperator $operator, string $right): string
    {
        return sprintf('(%s %s %s)', $left, $operator->value, $right);
    }

    #[NoDiscard]
    #[Override]
    public function compileArithmeticOperand(string $sql, float|int $value): string
    {
        return $sql;
    }

    #[NoDiscard]
    #[Override]
    public function compileModulus(string $left, string $right): string
    {
        return sprintf('MOD(%s, %s)', $left, $right);
    }

    #[NoDiscard]
    #[Override]
    public function compileCaseLiteral(float|int|string $value): string
    {
        return '?';
    }

    #[NoDiscard]
    #[Override]
    public function compileSubstring(string $column, string $start, string $length): string
    {
        return sprintf('SUBSTRING(%s, %s, %s)', $column, $start, $length);
    }

    #[NoDiscard]
    #[Override]
    public function compileLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf('%s LIKE %s ESCAPE %s', $column, $value, $escape),
            CaseSensitivity::Insensitive => sprintf('LOWER(%s) LIKE LOWER(%s) ESCAPE %s', $column, $value, $escape),
        };
    }

    #[NoDiscard]
    #[Override]
    public function compileNotLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf('%s NOT LIKE %s ESCAPE %s', $column, $value, $escape),
            CaseSensitivity::Insensitive => sprintf('LOWER(%s) NOT LIKE LOWER(%s) ESCAPE %s', $column, $value, $escape),
        };
    }
}
