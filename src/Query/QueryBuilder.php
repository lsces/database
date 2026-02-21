<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Closure;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Pluck;
use Fisharebest\Database\Query\Clauses\ColumnJoinCondition;
use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\Clauses\CommonTableExpression;
use Fisharebest\Database\Query\Clauses\FromSubClause;
use Fisharebest\Database\Query\Clauses\JoinClause;
use Fisharebest\Database\Query\Clauses\UnionClause;
use Fisharebest\Database\Query\Clauses\ValueJoinCondition;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Fisharebest\Database\Query\HavingClauses\BasicHavingClause;
use Fisharebest\Database\Query\HavingClauses\HavingClause;
use Fisharebest\Database\Query\HavingClauses\NestedHavingClause;
use Fisharebest\Database\Query\HavingClauses\RawHavingClause;
use Fisharebest\Database\Query\WhereClauses\BasicWhereClause;
use Fisharebest\Database\Query\WhereClauses\BetweenWhereClause;
use Fisharebest\Database\Query\WhereClauses\ExistsWhereClause;
use Fisharebest\Database\Query\WhereClauses\ILikeWhereClause;
use Fisharebest\Database\Query\WhereClauses\InWhereClause;
use Fisharebest\Database\Query\WhereClauses\InSubqueryWhereClause;
use Fisharebest\Database\Query\WhereClauses\LikeWhereClause;
use Fisharebest\Database\Query\WhereClauses\NestedWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotBetweenWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotExistsWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotILikeWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotInWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotInSubqueryWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotLikeWhereClause;
use Fisharebest\Database\Query\WhereClauses\NotNullWhereClause;
use Fisharebest\Database\Query\WhereClauses\NullWhereClause;
use Fisharebest\Database\Query\WhereClauses\RawWhereClause;
use Fisharebest\Database\Query\WhereClauses\RegexWhereClause;
use Fisharebest\Database\Query\WhereClauses\WhereClause;
use Generator;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;
use RuntimeException;
use stdClass;

/**
 * Fluent query builder. Driver-agnostic — delegates SQL generation to Grammar.
 *
 * @psalm-api
 */

final readonly class QueryBuilder implements Compilable
{
    /** @var list<Expression|string> */
    private array $columns;
    /** @var list<JoinClause> */
    private array $joins;
    /** @var list<WhereClause> */
    private array $wheres;
    /** @var list<Expression|string> */
    private array $groups;
    /** @var list<HavingClause> */
    private array $havings;
    /** @var list<ColumnOrderClause> */
    private array $orders;
    /** @var list<UnionClause> */
    private array $unions;
    /** @var list<CommonTableExpression> */
    private array $ctes;

    /**
     * @param array<Expression|string>     $columns
     * @param array<JoinClause>            $joins
     * @param array<WhereClause>           $wheres
     * @param array<Expression|string>     $groups
     * @param array<HavingClause>          $havings
     * @param array<ColumnOrderClause>     $orders
     * @param array<UnionClause>           $unions
     * @param array<CommonTableExpression> $ctes
     */
    public function __construct(
        private ConnectionInterface $connection,
        private GrammarInterface $grammar,
        private bool $distinct = false,
        array $columns = [],
        private string|null $from = null,
        private FromSubClause|null $from_sub = null,
        array $joins = [],
        array $wheres = [],
        array $groups = [],
        array $havings = [],
        array $orders = [],
        private int|null $limit = null,
        private int|null $offset = null,
        array $unions = [],
        array $ctes = [],
        private bool $for_update = false,
    ) {
        if (!array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }
        if (!array_is_list($joins)) {
            throw new InvalidArgumentException('Joins must be a list.');
        }
        if (!array_is_list($wheres)) {
            throw new InvalidArgumentException('Where clauses must be a list.');
        }
        if (!array_is_list($groups)) {
            throw new InvalidArgumentException('Groups must be a list.');
        }
        if (!array_is_list($havings)) {
            throw new InvalidArgumentException('Having clauses must be a list.');
        }
        if (!array_is_list($orders)) {
            throw new InvalidArgumentException('Orders must be a list.');
        }
        if (!array_is_list($unions)) {
            throw new InvalidArgumentException('Unions must be a list.');
        }
        if (!array_is_list($ctes)) {
            throw new InvalidArgumentException('Common table expressions must be a list.');
        }

        $this->columns = $columns;
        $this->joins = $joins;
        $this->wheres = $wheres;
        $this->groups = $groups;
        $this->havings = $havings;
        $this->orders = $orders;
        $this->unions = $unions;
        $this->ctes = $ctes;
    }

    /**
     * @param list<Expression|string>|null     $columns
     * @param list<JoinClause>|null            $joins
     * @param list<WhereClause>|null           $wheres
     * @param list<Expression|string>|null     $groups
     * @param list<HavingClause>|null          $havings
     * @param list<ColumnOrderClause>|null      $orders
     * @param list<UnionClause>|null           $unions
     * @param list<CommonTableExpression>|null $ctes
     */
    #[NoDiscard]
    private function with(
        bool|null $distinct = null,
        array|null $columns = null,
        string|null $from = null,
        FromSubClause|null $from_sub = null,
        array|null $joins = null,
        array|null $wheres = null,
        array|null $groups = null,
        array|null $havings = null,
        array|null $orders = null,
        int|null $limit = null,
        int|null $offset = null,
        array|null $unions = null,
        array|null $ctes = null,
        bool|null $for_update = null,
    ): self {
        return new self(
            connection: $this->connection,
            grammar: $this->grammar,
            distinct: $distinct ?? $this->distinct,
            columns: $columns ?? $this->columns,
            from: $from ?? $this->from,
            from_sub: $from_sub ?? $this->from_sub,
            joins: $joins ?? $this->joins,
            wheres: $wheres ?? $this->wheres,
            groups: $groups ?? $this->groups,
            havings: $havings ?? $this->havings,
            orders: $orders ?? $this->orders,
            limit: $limit ?? $this->limit,
            offset: $offset ?? $this->offset,
            unions: $unions ?? $this->unions,
            ctes: $ctes ?? $this->ctes,
            for_update: $for_update ?? $this->for_update,
        );
    }

    #[NoDiscard]
    public function isDistinct(): bool
    {
        return $this->distinct;
    }

    /**
     * @return list<Expression|string>
     */
    #[NoDiscard]
    public function getColumns(): array
    {
        return $this->columns;
    }

    #[NoDiscard]
    public function getFrom(): string|null
    {
        return $this->from;
    }

    #[NoDiscard]
    public function getFromSub(): FromSubClause|null
    {
        return $this->from_sub;
    }

    /**
     * @return list<JoinClause>
     */
    #[NoDiscard]
    public function getJoins(): array
    {
        return $this->joins;
    }

    /**
     * @return list<WhereClause>
     */
    #[NoDiscard]
    public function getWheres(): array
    {
        return $this->wheres;
    }

    public function validateCaseCondition(): void
    {
        if (
            $this->wheres === [] || $this->distinct || $this->columns !== [] || $this->from !== null
            || $this->from_sub !== null || $this->joins !== [] || $this->groups !== [] || $this->havings !== []
            || $this->orders !== [] || $this->limit !== null || $this->offset !== null || $this->unions !== []
            || $this->ctes !== [] || $this->for_update
        ) {
            throw new InvalidArgumentException('CASE WHEN callback must contain only non-empty WHERE conditions');
        }

        foreach ($this->wheres as $where) {
            if ($where instanceof NestedWhereClause) {
                $where->query->validateCaseCondition();
            } elseif (
                $where instanceof ExistsWhereClause || $where instanceof NotExistsWhereClause
                || $where instanceof InSubqueryWhereClause || $where instanceof NotInSubqueryWhereClause
            ) {
                throw new InvalidArgumentException('CASE WHEN conditions do not support subqueries');
            }
        }
    }

    /**
     * @return list<Expression|string>
     */
    #[NoDiscard]
    public function getGroups(): array
    {
        return $this->groups;
    }

    /**
     * @return list<HavingClause>
     */
    #[NoDiscard]
    public function getHavings(): array
    {
        return $this->havings;
    }

    /**
     * @return list<ColumnOrderClause>
     */
    #[NoDiscard]
    public function getOrders(): array
    {
        return $this->orders;
    }

    #[NoDiscard]
    public function getLimit(): int|null
    {
        return $this->limit;
    }

    #[NoDiscard]
    public function getOffset(): int|null
    {
        return $this->offset;
    }

    /**
     * @return list<UnionClause>
     */
    #[NoDiscard]
    public function getUnions(): array
    {
        return $this->unions;
    }

    /**
     * @return list<CommonTableExpression>
     */
    #[NoDiscard]
    public function getCtes(): array
    {
        return $this->ctes;
    }

    /**
     * Table aliases defined in this query (FROM, JOINs, CTEs, subqueries).
     * Used by the grammar to avoid prefixing alias references in column expressions.
     *
     * @return list<string>
     */
    #[NoDiscard]
    public function getAliases(): array
    {
        $aliases = [];

        if ($this->from !== null && preg_match('/\s+as\s+(.+)/i', $this->from, $matches) === 1) {
            $aliases[] = $matches[1];
        }

        if ($this->from_sub !== null) {
            $aliases[] = $this->from_sub->alias;
        }

        foreach ($this->joins as $join) {
            if (preg_match('/\s+as\s+(.+)/i', $join->table, $matches) === 1) {
                $aliases[] = $matches[1];
            }
        }

        foreach ($this->ctes as $cte) {
            $aliases[] = $cte->name;
        }

        return $aliases;
    }

    #[NoDiscard]
    public function select(Expression|string ...$columns): self
    {
        if ($columns === []) {
            return $this->with(columns: ['*']);
        }

        return $this->with(columns: array_values($columns));
    }

    #[NoDiscard]
    public function distinct(): self
    {
        return $this->with(distinct: true);
    }

    #[NoDiscard]
    public function forUpdate(): self
    {
        return $this->with(for_update: true);
    }

    #[NoDiscard]
    public function isForUpdate(): bool
    {
        return $this->for_update;
    }

    #[NoDiscard]
    public function selectSub(self|Closure $query, string $alias): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        $expression = new RawExpression(
            '(' . $query->toSql() . ') AS ' . $this->grammar->wrapColumn($alias),
            $query->getBindings(),
        );

        $columns   = $this->columns;
        $columns[] = $expression;

        return $this->with(columns: $columns);
    }

    #[NoDiscard]
    public function from(string $table, string|null $alias = null): self
    {
        if ($this->from !== null) {
            throw new LogicException('Cannot have multiple FROM clauses');
        }

        if ($alias !== null) {
            return $this->with(from: $table . ' AS ' . $alias);
        }

        return $this->with(from: $table);
    }

    #[NoDiscard]
    public function fromSub(self|Closure $query, string $alias): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        return $this->with(from_sub: new FromSubClause(query: $query, alias: $alias));
    }

    /**
     * @param array<string, string|Value> $conditions
     */
    #[NoDiscard]
    public function join(string $table, array $conditions = []): self
    {
        return $this->addJoin($table, JoinType::Inner, $conditions);
    }

    /**
     * @param array<string, string|Value> $conditions
     */
    #[NoDiscard]
    public function leftJoin(string $table, array $conditions = []): self
    {
        return $this->addJoin($table, JoinType::Left, $conditions);
    }

    #[NoDiscard]
    public function crossJoin(string $table): self
    {
        return $this->addJoin($table, JoinType::Cross, []);
    }

    /**
     * @param array<string, string|Value> $conditions
     */
    #[NoDiscard]
    private function addJoin(string $table, JoinType $type, array $conditions): self
    {
        $parsed = [];

        foreach ($conditions as $left => $right) {
            if ($right instanceof Value) {
                $parsed[] = new ValueJoinCondition(left: $left, value: $right);
            } else {
                $parsed[] = new ColumnJoinCondition(left: $left, right: $right);
            }
        }

        $joins   = $this->joins;
        $joins[] = new JoinClause(table: $table, type: $type, conditions: $parsed);

        return $this->with(joins: $joins);
    }

    #[NoDiscard]
    private function where(
        Expression|string $column,
        ComparisonOperator $operator,
        Expression|float|int|string $value,
    ): self {
        $wheres   = $this->wheres;
        $wheres[] = new BasicWhereClause(
            column: $column,
            operator: $operator,
            value: $value,
            boolean: LogicalOperator::And,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::Equal, $value);
    }

    #[NoDiscard]
    public function whereNotEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::NotEqual, $value);
    }

    #[NoDiscard]
    public function whereGreaterThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::GreaterThan, $value);
    }

    #[NoDiscard]
    public function whereGreaterThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::GreaterThanOrEqual, $value);
    }

    #[NoDiscard]
    public function whereLessThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::LessThan, $value);
    }

    #[NoDiscard]
    public function whereLessThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->where($column, ComparisonOperator::LessThanOrEqual, $value);
    }

    #[NoDiscard]
    public function whereILike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new ILikeWhereClause(column: $column, value: $value, escape: $escape);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereLike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new LikeWhereClause(column: $column, value: $value, escape: $escape);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNotLike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotLikeWhereClause(column: $column, value: $value, escape: $escape);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereRegex(Expression|string $column, Expression|string $value): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new RegexWhereClause(column: $column, value: $value, case_sensitivity: CaseSensitivity::Sensitive);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereIRegex(Expression|string $column, Expression|string $value): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new RegexWhereClause(
            column: $column,
            value: $value,
            case_sensitivity: CaseSensitivity::Insensitive,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    private function orWhere(
        Expression|string $column,
        ComparisonOperator $operator,
        Expression|float|int|string $value,
    ): self {
        $wheres   = $this->wheres;
        $wheres[] = new BasicWhereClause(
            column: $column,
            operator: $operator,
            value: $value,
            boolean: LogicalOperator::Or,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::Equal, $value);
    }

    #[NoDiscard]
    public function orWhereNotEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::NotEqual, $value);
    }

    #[NoDiscard]
    public function orWhereGreaterThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::GreaterThan, $value);
    }

    #[NoDiscard]
    public function orWhereGreaterThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::GreaterThanOrEqual, $value);
    }

    #[NoDiscard]
    public function orWhereLessThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::LessThan, $value);
    }

    #[NoDiscard]
    public function orWhereLessThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->orWhere($column, ComparisonOperator::LessThanOrEqual, $value);
    }

    #[NoDiscard]
    public function orWhereILike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new ILikeWhereClause(column: $column, value: $value, escape: $escape, boolean: LogicalOperator::Or);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereLike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new LikeWhereClause(column: $column, value: $value, escape: $escape, boolean: LogicalOperator::Or);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereNotILike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotILikeWhereClause(
            column: $column,
            value: $value,
            escape: $escape,
            boolean: LogicalOperator::Or,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereNotLike(Expression|string $column, Expression|string $value, string $escape = '\\'): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotLikeWhereClause(
            column: $column,
            value: $value,
            escape: $escape,
            boolean: LogicalOperator::Or,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereRegex(Expression|string $column, Expression|string $value): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new RegexWhereClause(
            column: $column,
            value: $value,
            case_sensitivity: CaseSensitivity::Sensitive,
            boolean: LogicalOperator::Or,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereIRegex(Expression|string $column, Expression|string $value): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new RegexWhereClause(
            column: $column,
            value: $value,
            case_sensitivity: CaseSensitivity::Insensitive,
            boolean: LogicalOperator::Or,
        );

        return $this->with(wheres: $wheres);
    }

    /**
     * @param array<float|int|string|null> $values
     */
    #[NoDiscard]
    public function whereIn(Expression|string $column, array $values): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new InWhereClause(
            column: $column,
            values: $values,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereInSubquery(Expression|string $column, self|Closure $query): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new InSubqueryWhereClause(column: $column, query: $query);

        return $this->with(wheres: $wheres);
    }

    /**
     * @param array<float|int|string|null> $values
     */
    #[NoDiscard]
    public function whereNotIn(Expression|string $column, array $values): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotInWhereClause(
            column: $column,
            values: $values,
        );

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNotInSubquery(Expression|string $column, self|Closure $query): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new NotInSubqueryWhereClause(column: $column, query: $query);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNull(Expression|string $column): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NullWhereClause(column: $column);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereNull(Expression|string $column): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NullWhereClause(column: $column, boolean: LogicalOperator::Or);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNotNull(Expression|string $column): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotNullWhereClause(column: $column);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereBetween(Expression|string $column, float|int|string $lower, float|int|string $upper): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new BetweenWhereClause(column: $column, lower: $lower, upper: $upper);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNotBetween(Expression|string $column, float|int|string $lower, float|int|string $upper): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new NotBetweenWhereClause(column: $column, lower: $lower, upper: $upper);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereExists(self|Closure $query): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new ExistsWhereClause(query: $query);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNotExists(self|Closure $query): self
    {
        $query = $this->resolveSubquery($query, 'Subquery callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new NotExistsWhereClause(query: $query);

        return $this->with(wheres: $wheres);
    }

    /**
     * @param array<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function whereRaw(string $sql, array $bindings = []): self
    {
        $wheres   = $this->wheres;
        $wheres[] = new RawWhereClause(sql: $sql, bindings: $bindings);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function whereNested(Closure $callback): self
    {
        $nested = $this->resolveSubquery($callback, 'Nested where callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new NestedWhereClause(query: $nested, boolean: LogicalOperator::And);

        return $this->with(wheres: $wheres);
    }

    #[NoDiscard]
    public function orWhereNested(Closure $callback): self
    {
        $nested = $this->resolveSubquery($callback, 'Nested where callback must return a QueryBuilder');

        $wheres   = $this->wheres;
        $wheres[] = new NestedWhereClause(query: $nested, boolean: LogicalOperator::Or);

        return $this->with(wheres: $wheres);
    }

    /**
     * Group the result set by one or more columns.
     *
     * Unlike the additive clause methods (where*(), join*()), which
     * take a single item per call and are designed to be chained, groupBy() is
     * variadic and expects the complete list of grouping columns in one call.
     * A second call is therefore treated as a mistake and rejected, rather than
     * silently appending to — or replacing — the earlier columns. Pass every
     * grouping column in a single call: groupBy('country', 'city').
     */
    #[NoDiscard]
    public function groupBy(Expression|string ...$columns): self
    {
        if ($this->groups !== []) {
            throw new LogicException('groupBy() may only be called once per query.');
        }

        return $this->with(groups: array_values($columns));
    }

    #[NoDiscard]
    private function having(
        Expression|string $column,
        ComparisonOperator $operator,
        Expression|float|int|string|null $value,
        LogicalOperator $boolean = LogicalOperator::And,
    ): self {
        $havings   = $this->havings;
        $havings[] = new BasicHavingClause(column: $column, operator: $operator, value: $value, boolean: $boolean);

        return $this->with(havings: $havings);
    }

    #[NoDiscard]
    public function havingEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::Equal, $value);
    }

    #[NoDiscard]
    public function havingNotEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::NotEqual, $value);
    }

    #[NoDiscard]
    public function havingGreaterThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::GreaterThan, $value);
    }

    #[NoDiscard]
    public function havingGreaterThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::GreaterThanOrEqual, $value);
    }

    #[NoDiscard]
    public function havingLessThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::LessThan, $value);
    }

    #[NoDiscard]
    public function havingLessThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::LessThanOrEqual, $value);
    }

    #[NoDiscard]
    public function orHavingEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::Equal, $value, LogicalOperator::Or);
    }

    #[NoDiscard]
    public function orHavingNotEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::NotEqual, $value, LogicalOperator::Or);
    }

    #[NoDiscard]
    public function orHavingGreaterThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::GreaterThan, $value, LogicalOperator::Or);
    }

    #[NoDiscard]
    public function orHavingGreaterThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::GreaterThanOrEqual, $value, LogicalOperator::Or);
    }

    #[NoDiscard]
    public function orHavingLessThan(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::LessThan, $value, LogicalOperator::Or);
    }

    #[NoDiscard]
    public function orHavingLessThanOrEqual(Expression|string $column, Expression|float|int|string $value): self
    {
        return $this->having($column, ComparisonOperator::LessThanOrEqual, $value, LogicalOperator::Or);
    }

    /**
     * @param array<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function havingRaw(string $sql, array $bindings = []): self
    {
        $havings   = $this->havings;
        $havings[] = new RawHavingClause(sql: $sql, bindings: $bindings, boolean: LogicalOperator::And);

        return $this->with(havings: $havings);
    }

    /**
     * @param array<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public function orHavingRaw(string $sql, array $bindings = []): self
    {
        $havings   = $this->havings;
        $havings[] = new RawHavingClause(sql: $sql, bindings: $bindings, boolean: LogicalOperator::Or);

        return $this->with(havings: $havings);
    }

    #[NoDiscard]
    public function havingNested(Closure $callback): self
    {
        $nested = $this->resolveSubquery($callback, 'Nested having callback must return a QueryBuilder');

        $havings   = $this->havings;
        $havings[] = new NestedHavingClause(query: $nested, boolean: LogicalOperator::And);

        return $this->with(havings: $havings);
    }

    #[NoDiscard]
    public function orHavingNested(Closure $callback): self
    {
        $nested = $this->resolveSubquery($callback, 'Nested having callback must return a QueryBuilder');

        $havings   = $this->havings;
        $havings[] = new NestedHavingClause(query: $nested, boolean: LogicalOperator::Or);

        return $this->with(havings: $havings);
    }

    #[NoDiscard]
    public function orderBy(ColumnOrderClause ...$orders): self
    {
        if ($orders === []) {
            throw new InvalidArgumentException('orderBy() requires at least one ordering.');
        }

        if ($this->orders !== []) {
            throw new LogicException('orderBy() may only be called once per query.');
        }

        return $this->with(orders: array_values($orders));
    }

    #[NoDiscard]
    public function limit(int $limit): self
    {
        if ($limit <= 0) {
            throw new InvalidArgumentException('LIMIT must be greater than zero.');
        }

        return $this->with(limit: $limit);
    }

    #[NoDiscard]
    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('OFFSET must be zero or greater.');
        }

        return $this->with(offset: $offset);
    }

    #[NoDiscard]
    public function skip(int $offset): self
    {
        return $this->offset($offset);
    }

    #[NoDiscard]
    public function take(int $limit): self
    {
        return $this->limit($limit);
    }

    /**
     * Ensure the query returns at most one row.
     * Validates that any existing offset is zero and any existing limit is one.
     */
    #[NoDiscard]
    public function limitOne(): self
    {
        if ($this->offset !== null && $this->offset !== 0) {
            throw new LogicException('limitOne() requires offset to be zero.');
        }

        if ($this->limit !== null && $this->limit !== 1) {
            throw new LogicException('limitOne() requires limit to be one.');
        }

        return $this->with(limit: 1);
    }

    #[NoDiscard]
    public function union(self $query): self
    {
        $unions   = $this->unions;
        $unions[] = new UnionClause(query: $query, type: UnionType::Distinct);

        return $this->with(unions: $unions);
    }

    #[NoDiscard]
    public function unionAll(self $query): self
    {
        $unions   = $this->unions;
        $unions[] = new UnionClause(query: $query, type: UnionType::All);

        return $this->with(unions: $unions);
    }

    /**
     * @param array<int, string>|null $columns
     */
    #[NoDiscard]
    public function withCte(string $name, self $query, array|null $columns = null): self
    {
        $cte = new CommonTableExpression(
            name: $name,
            query: $query,
            columns: $columns === null ? null : array_values($columns),
            recursive: false,
        );

        $ctes   = $this->ctes;
        $ctes[] = $cte;

        return $this->with(ctes: $ctes);
    }

    /**
     * @param array<int, string>|null $columns
     */
    #[NoDiscard]
    public function withRecursiveCte(
        string $name,
        self $initial,
        self $recursive,
        array|null $columns = null,
    ): self {
        $cte = new CommonTableExpression(
            name: $name,
            query: $initial->unionAll($recursive),
            columns: $columns === null ? null : array_values($columns),
            recursive: true,
        );

        $ctes   = $this->ctes;
        $ctes[] = $cte;

        return $this->with(ctes: $ctes);
    }

    #[NoDiscard]
    #[Override]
    public function toSql(): string
    {
        return $this->grammar->compileSelect($this)->sql;
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return $this->grammar->compileSelect($this)->bindings;
    }

    /**
     * @template T of object
     * @template TCollection of object
     *
     * @param class-string<T>                $as - Map each row to this object
     * @param class-string<TCollection>|null $in - Wrap the result in this collection
     *
     * @return ($in is null ? list<T> : TCollection)
     */
    #[NoDiscard]
    public function get(string $as = stdClass::class, string|null $in = null): array|object
    {
        $compiled = $this->grammar->compileSelect($this);

        $result = array_values($this->connection->select($compiled->sql, $compiled->bindings, $as));

        if ($in !== null) {
            return new $in($result);
        }

        return $result;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    #[NoDiscard]
    public function first(string $class = stdClass::class): object|null
    {
        $query = $this->limitOne();
        $compiled = $this->grammar->compileSelect($query);

        return $this->connection->selectRow($compiled->sql, $compiled->bindings, $class);
    }

    /**
     * Return a single scalar value from the first row.
     */
    #[NoDiscard]
    public function value(Expression|string $column): bool|float|int|string|null
    {
        $query    = $this->select($column)->limitOne();
        $compiled = $this->grammar->compileSelect($query);

        return $this->connection->selectOne($compiled->sql, $compiled->bindings);
    }

    /**
     * @template TCollection of object
     *
     * @param class-string<TCollection>|null $in - Wrap the result in this collection
     *
     * @return ($in is null ? array<array-key, bool|float|int|string|null> : TCollection)
     */
    #[NoDiscard]
    public function pluck(
        Expression|string $column,
        Expression|string|null $key = null,
        string|null $in = null,
    ): array|object {
        if ($this->columns !== []) {
            throw new LogicException('Cannot call pluck() after select() - pluck() selects its own columns.');
        }

        if ($key === null) {
            $query = $this->select($column);
        } else {
            $query = $this->select($column, $key);
        }

        $compiled = $this->grammar->compileSelect($query);
        $plucked = [];

        foreach ($this->connection->selectCursor($compiled->sql, $compiled->bindings, Pluck::class) as $row) {
            if ($key === null) {
                $plucked[] = $row->value();
            } else {
                $plucked[$row->key()] = $row->value();
            }
        }

        if ($in !== null) {
            return new $in($plucked);
        }

        return $plucked;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return Generator<int, T>
     */
    #[NoDiscard]
    public function cursor(string $class = stdClass::class): Generator
    {
        $compiled = $this->grammar->compileSelect($this);

        return $this->connection->selectCursor($compiled->sql, $compiled->bindings, $class);
    }

    #[NoDiscard]
    public function exists(): bool
    {
        $compiled = $this->grammar->compileExists($this);

        // MySQL/PostgreSQL/SQLite return true/false, SQL Server returns 1/0
        return (bool) $this->connection->selectOne($compiled->sql, $compiled->bindings);
    }

    #[NoDiscard]
    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    #[NoDiscard]
    public function count(string $column = '*'): int
    {
        $compiled = $this->grammar->compileCount($this, $column);

        $result = $this->connection->selectOne($compiled->sql, $compiled->bindings);

        return self::toInt($result);
    }

    #[NoDiscard]
    public function countDistinct(string $column): int
    {
        $compiled = $this->grammar->compileCountDistinct($this, $column);

        $result = $this->connection->selectOne($compiled->sql, $compiled->bindings);

        return self::toInt($result);
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    public function insert(array $values): void
    {
        $compiled = $this->grammar->compileInsert($this, $values);

        $this->connection->insert($compiled->sql, $compiled->bindings);
    }

    /**
     * @param array<int, array<string, Expression|float|int|string|null>> $rows
     */
    public function insertBatch(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        if ($this->grammar->supportsBatchInsert()) {
            $compiled = $this->grammar->compileInsertBatch($this, $rows);

            $this->connection->insert($compiled->sql, $compiled->bindings);

            return;
        }

        // Engines that lack multi-row VALUES syntax (e.g. Firebird)
        foreach ($rows as $row) {
            $compiled = $this->grammar->compileInsert($this, $row);
            $this->connection->insert($compiled->sql, $compiled->bindings);
        }
    }

    /**
     * @param list<string> $columns Target columns in the order selected by $select
     */
    public function insertFrom(array $columns, self|Closure $select): void
    {
        $select   = $this->resolveSubquery($select, 'Select callback must return a QueryBuilder');
        $compiled = $this->grammar->compileInsertFrom($this, $columns, $select);

        $this->connection->insert($compiled->sql, $compiled->bindings);
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    #[NoDiscard]
    public function insertGetId(array $values, string $id_column): int
    {
        $compiled = $this->grammar->compileInsertGetId($this, $values, $id_column);

        if ($this->grammar->supportsReturning()) {
            // Engines with RETURNING/OUTPUT — the ID comes back in the result
            $result = $this->connection->selectOne($compiled->sql, $compiled->bindings);

            if ($result === null) {
                throw new LogicException('INSERT/RETURNING query did not return a row');
            }

            return self::toInt($result);
        }

        // Engines without RETURNING (e.g. MySQL) — use lastInsertId()
        $this->connection->insert($compiled->sql, $compiled->bindings);

        return $this->connection->lastInsertId();
    }

    /**
     * @param array<string,Expression|float|int|string|null> $values
     */
    public function update(array $values): int
    {
        $compiled = $this->grammar->compileUpdate($this, $values);

        return $this->connection->update($compiled->sql, $compiled->bindings);
    }

    public function delete(): int
    {
        $compiled = $this->grammar->compileDelete($this);

        return $this->connection->delete($compiled->sql, $compiled->bindings);
    }

    /**
     * @param array<string,float|int|string> $key_values
     * @param array<string,Expression|float|int|string|null> $insert_values
     * @param array<string,Expression|float|int|string|null>|null $update_values
     */
    public function insertOrUpdate(
        array $key_values,
        array $insert_values,
        array|null $update_values = null,
    ): int {
        $compiled = $this->grammar->compileInsertOrUpdate(
            $this,
            $key_values,
            $insert_values,
            $update_values ?? $insert_values,
        );

        return $this->connection->update($compiled->sql, $compiled->bindings);
    }

    /**
     * @param list<float|int|string|null> $bindings
     */
    #[NoDiscard]
    public static function raw(string $sql, array $bindings = []): RawExpression
    {
        return new RawExpression($sql, $bindings);
    }

    /**
     * Resolve a subquery argument to a QueryBuilder. A Closure is invoked with a fresh
     * builder (sharing this connection and grammar); an existing builder is returned as-is.
     * The result is validated so a callback that forgets to return the builder fails loudly.
     */
    #[NoDiscard]
    private function resolveSubquery(self|Closure $query, string $error): self
    {
        if ($query instanceof Closure) {
            $query = $query(new self(connection: $this->connection, grammar: $this->grammar));
        }

        if (!$query instanceof self) {
            throw new InvalidArgumentException($error);
        }

        return $query;
    }

    /**
     * Coerce a scalar aggregate/identity result to an integer.
     *
     * Callers (count, countDistinct, insertGetId) always expect an integral
     * result. Databases may return it natively as an int or, via some PDO
     * drivers, as a numeric string. Any other type indicates a genuine
     * problem (e.g. a noninteger primary key returned by insertGetId), so we
     * fail loudly rather than silently masking it as zero.
     */
    #[NoDiscard]
    private static function toInt(bool|float|int|string|null $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new RuntimeException(sprintf(
            'Expected an integer result, got %s',
            get_debug_type($value),
        ));
    }
}
