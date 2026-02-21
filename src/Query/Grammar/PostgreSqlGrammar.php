<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Grammar;

use Fisharebest\Database\Query\CaseSensitivity;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\QueryBuilder;
use NoDiscard;
use Override;

use function sprintf;

/**
 * PostgreSQL grammar — ILIKE, ~ regex, ON CONFLICT DO UPDATE, RETURNING.
 */
final readonly class PostgreSqlGrammar extends AbstractSqlGrammar
{
    #[NoDiscard]
    #[Override]
    public function compileCaseLiteral(float|int|string $value): string
    {
        if (is_int($value)) {
            return 'CAST(? AS BIGINT)';
        }

        return is_float($value) ? 'CAST(? AS DOUBLE PRECISION)' : 'CAST(? AS TEXT)';
    }

    #[NoDiscard]
    #[Override]
    public function compileSubstring(string $column, string $start, string $length): string
    {
        return sprintf('SUBSTRING(%s, CAST(%s AS INTEGER), CAST(%s AS INTEGER))', $column, $start, $length);
    }

    #[NoDiscard]
    #[Override]
    public function compileArithmeticOperand(string $sql, float|int $value): string
    {
        return sprintf('CAST(%s AS %s)', $sql, is_int($value) ? 'BIGINT' : 'DOUBLE PRECISION');
    }

    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::PostgreSQL;
    }

    #[NoDiscard]
    #[Override]
    public function compileDelete(QueryBuilder $query): CompiledQuery
    {
        $limit = $query->getLimit();

        return $limit === null
            ? parent::compileDelete($query)
            : $this->compileDeleteWithRowId($query, 'ctid', $limit);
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
            CaseSensitivity::Insensitive => sprintf('%s ILIKE %s ESCAPE %s', $column, $value, $escape),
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
            CaseSensitivity::Insensitive => sprintf('%s NOT ILIKE %s ESCAPE %s', $column, $value, $escape),
        };
    }

    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf('%s ~ %s', $column, $value),
            CaseSensitivity::Insensitive => sprintf("%s ~* %s", $column, $value),
        };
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
        return $this->compileConflictInsertOrUpdate($query, $key_values, $insert_values, $update_values);
    }
}
