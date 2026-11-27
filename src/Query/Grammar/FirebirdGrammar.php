<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Grammar;

use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\AliasedExpression;
use Fisharebest\Database\Query\ArithmeticOperator;
use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\Clauses\ColumnOrderClause;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\Ordinal;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\Value;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;

use function count;
use function implode;
use function preg_match;
use function trim;
use function sprintf;

/**
 * Firebird grammar — ROWS m TO n pagination, LIST(), MERGE.
 */
final readonly class FirebirdGrammar extends AbstractSqlGrammar
{
    /**
     * Firebird cannot infer the type of a bare parameter in the SELECT list ("SELECT ? AS x" fails with
     * -804 Data type unknown), so give it one.
     *
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    protected function compileSelectColumn(Expression $column, array $aliases): string
    {
        $value = $this->bareParameter($column);

        if ($value !== null) {
            return $this->compileCaseLiteral($value);
        }

        if ($column instanceof AliasedExpression && $column->expression instanceof Expression) {
            $value = $this->bareParameter($column->expression);

            if ($value !== null) {
                return $this->compileCaseLiteral($value) . ' AS ' . $this->quoteIdentifier($column->alias);
            }
        }

        return parent::compileSelectColumn($column, $aliases);
    }

    /**
     * Firebird has no CONCAT() function.
     *
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileConcatFunction(array $parts): string
    {
        return sprintf('(%s)', implode(' || ', $parts));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileGreatest(array $parts): string
    {
        return sprintf('MAXVALUE(%s)', implode(', ', $parts));
    }

    /**
     * @param array<int,string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileLeast(array $parts): string
    {
        return sprintf('MINVALUE(%s)', implode(', ', $parts));
    }

    /**
     * The value of an expression that is just a single bound parameter, e.g. DB::value(0), otherwise null.
     */
    private function bareParameter(Expression $expression): float|int|string|null
    {
        if ($expression instanceof Value) {
            return $expression->value;
        }

        if ($expression instanceof RawExpression && $expression->sql === '?' && count($expression->bindings) === 1) {
            $value = $expression->bindings[0];

            return is_int($value) || is_float($value) || is_string($value) ? $value : null;
        }

        return null;
    }

    #[NoDiscard]
    #[Override]
    public function compileCaseLiteral(float|int|string $value): string
    {
        if (is_int($value)) {
            return 'CAST(? AS BIGINT)';
        }

        if (is_float($value)) {
            return 'CAST(? AS DOUBLE PRECISION)';
        }

        $length = strlen($value);

        return $length > 8191
            ? 'CAST(? AS BLOB SUB_TYPE TEXT)'
            : sprintf('CAST(? AS VARCHAR(%d) CHARACTER SET UTF8)', max(1, $length));
    }

    #[NoDiscard]
    #[Override]
    public function compileSubstring(string $column, string $start, string $length): string
    {
        return sprintf('SUBSTRING(%s FROM CAST(%s AS INTEGER) FOR CAST(%s AS INTEGER))', $column, $start, $length);
    }

    #[NoDiscard]
    #[Override]
    public function compileArithmetic(string $left, ArithmeticOperator $operator, string $right): string
    {
        $sql = parent::compileArithmetic($left, $operator, $right);

        if (PHP_VERSION_ID < 80400) {
            if ($operator === ArithmeticOperator::Multiply || $operator === ArithmeticOperator::Divide) {
                return sprintf('CAST(%s AS DOUBLE PRECISION)', $sql);
            }
        }

        return $sql;
    }

    #[NoDiscard]
    #[Override]
    public function compileArithmeticOperand(string $sql, float|int $value): string
    {
        if (is_int($value)) {
            // Older Firebird clients cannot describe the wider results of BIGINT arithmetic.
            $type = PHP_VERSION_ID < 80400 ? 'INTEGER' : 'BIGINT';
        } else {
            $type = 'DOUBLE PRECISION';
        }

        return sprintf('CAST(%s AS %s)', $sql, $type);
    }

    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::Firebird;
    }

    #[NoDiscard]
    #[Override]
    protected function compileLock(QueryBuilder $query): string
    {
        // FOR UPDATE alone controls cursor buffering in Firebird, not row locking.
        return 'WITH LOCK';
    }

    #[NoDiscard]
    #[Override]
    public function compileGroupConcat(string $column, string $separator = ','): string
    {
        return sprintf("LIST(%s, '%s')", $column, str_replace("'", "''", $separator));
    }

    #[NoDiscard]
    #[Override]
    public function compileDelete(QueryBuilder $query): CompiledQuery
    {
        $compiled = parent::compileDelete($query);
        $limit    = $query->getLimit();

        if ($limit === null) {
            return $compiled;
        }

        return new CompiledQuery($compiled->sql . ' ROWS ?', [...$compiled->bindings, $limit]);
    }

    /**
     * Firebird infers the data-type of a bound ESCAPE parameter from the left-hand operand.  When that is a BLOB,
     * the escape character cannot be converted, and the query fails with "conversion error from string BLOB".
     * Casting the parameter to a single character avoids this.
     */
    #[NoDiscard]
    #[Override]
    public function compileLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string {
        return parent::compileLike(
            column: $column,
            value: $value,
            escape: $this->castEscape($escape),
            case_sensitivity: $case_sensitivity,
        );
    }

    #[NoDiscard]
    #[Override]
    public function compileNotLike(
        string $column,
        string $value,
        string $escape,
        CaseSensitivity $case_sensitivity,
    ): string {
        return parent::compileNotLike(
            column: $column,
            value: $value,
            escape: $this->castEscape($escape),
            case_sensitivity: $case_sensitivity,
        );
    }

    private function castEscape(string $escape): string
    {
        return $escape === '?' ? 'CAST(? AS CHAR(1))' : $escape;
    }

    /**
     * Firebird supports a limited subset of regular expressions.  This excludes ^ and $ anchors.
     * It also matches the entire string - so we add leading/trailing % characters to get a substring match.
     */
    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf(
                "%s SIMILAR TO ('%%' || %s || '%%')",
                $column,
                $value,
            ),
            CaseSensitivity::Insensitive => sprintf(
                "LOWER(%s) SIMILAR TO ('%%' || LOWER(%s) || '%%')",
                $column,
                $value,
            ),
        };
    }

    /**
     * Firebird requires ordinal column positions (not names) in the ORDER BY
     * of a UNION query.
     *
     * @param list<float|int|string|null> $bindings
     * @param list<string>                $aliases
     */
    #[NoDiscard]
    #[Override]
    protected function compileOrders(QueryBuilder $query, array &$bindings, array $aliases): string
    {
        if ($query->getUnions() === []) {
            return parent::compileOrders($query, $bindings, $aliases);
        }

        $orders = $query->getOrders();
        if ($orders === []) {
            return '';
        }

        $columns = $query->getColumns();
        $parts   = [];

        foreach ($orders as $order) {
            if (!$order instanceof ColumnOrderClause) {
                throw new InvalidArgumentException('Invalid ORDER clause');
            }

            $position = $order->column instanceof Ordinal
                ? $order->column->position
                : $this->unionOrderPosition($order->column, $columns, $aliases);
            $parts[] = sprintf('%d %s', $position, $this->compileOrderDirection($order->direction));
        }

        return sprintf('ORDER BY %s', implode(', ', $parts));
    }

    /**
     * Resolve the 1-based position of an ORDER BY column within the SELECT list.
     *
     * @param list<Expression|string> $columns
     * @param list<string>            $aliases
     */
    private function unionOrderPosition(Expression|string $column, array $columns, array $aliases): int
    {
        $target = $this->orderIdentifier($column, $aliases);

        foreach ($columns as $index => $select) {
            if ($this->orderIdentifier($select, $aliases) === $target) {
                return $index + 1;
            }
        }

        throw new LogicException('ORDER BY column not found in SELECT list for UNION query');
    }

    /**
     * @param list<string> $aliases
     */
    private function orderIdentifier(Expression|string $value, array $aliases): string
    {
        if ($value instanceof AliasedExpression) {
            return $value->alias;
        }

        if ($value instanceof Expression) {
            return $value->compile($this, $aliases);
        }

        // "table.column AS alias" - the alias is the name of the result column.
        if (preg_match('/\sAS\s+(\S+)\s*$/i', $value, $match) === 1) {
            return trim($match[1], '"`[]');
        }

        $parts = explode('.', $value);

        return end($parts);
    }

    /**
     * @param array<int, float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileLimit(QueryBuilder $query, array &$bindings): string
    {
        return '';
    }

    #[NoDiscard]
    #[Override]
    public function compileOffset(QueryBuilder $query, array &$bindings): string
    {
        return '';
    }

    /**
     * @param array<int, float|int|string|null> $bindings
     */
    #[NoDiscard]
    #[Override]
    public function compileOffsetAndLimit(QueryBuilder $query, array &$bindings): string
    {
        $limit  = $query->getLimit();
        $offset = $query->getOffset();
        if ($limit === null && ($offset === null || $offset === 0)) {
            return '';
        }

        // Firebird uses ROWS m TO n (1-based inclusive)
        $offset ??= 0;

        if ($limit === null) {
            $bindings[] = $offset + 1;

            return 'ROWS ? TO 2147483647';
        }

        $bindings[] = $offset + 1;
        $bindings[] = $offset + $limit;

        return 'ROWS ? TO ?';
    }

    #[NoDiscard]
    #[Override]
    public function compileExists(QueryBuilder $query): CompiledQuery
    {
        $select = $this->compileSelect($query);

        return new CompiledQuery(
            sprintf('SELECT CASE WHEN EXISTS (%s) THEN 1 ELSE 0 END FROM RDB$DATABASE', $select->sql),
            $select->bindings,
        );
    }

    #[NoDiscard]
    #[Override]
    public function supportsBatchInsert(): bool
    {
        return false;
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
        return $this->compileMergeInsertOrUpdate(
            $query,
            $key_values,
            $insert_values,
            $update_values,
            'RDB$DATABASE',
        );
    }
}
