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
 * SQLite grammar — GROUP_CONCAT, ON CONFLICT DO UPDATE.
 * Uses standard double-quote identifier wrapping (inherited from base).
 */
final readonly class SqliteGrammar extends AbstractSqlGrammar
{
    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::SQLite;
    }

    #[NoDiscard]
    #[Override]
    public function compileDelete(QueryBuilder $query): CompiledQuery
    {
        $limit = $query->getLimit();

        return $limit === null
            ? parent::compileDelete($query)
            : $this->compileDeleteWithRowId($query, 'rowid', $limit);
    }

    #[NoDiscard]
    #[Override]
    protected function compileLock(QueryBuilder $query): string
    {
        return '';
    }

    #[NoDiscard]
    #[Override]
    public function compileLength(string $column): string
    {
        return sprintf('LENGTH(%s)', $column);
    }

    #[NoDiscard]
    #[Override]
    public function compileGroupConcat(string $column, string $separator = ','): string
    {
        return sprintf("GROUP_CONCAT(%s, '%s')", $column, str_replace("'", "''", $separator));
    }

    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        // CLI builds of SQLite have a built-in REGEXP function, with the pattern as the first parameter.
        // But it does not support pattern modifiers such as '(?i)'. So, we register our own version in the connection.
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf('REGEXP(%s, %s)', $column, $value),
            CaseSensitivity::Insensitive => sprintf("REGEXP(%s, CONCAT('(?i)', %s))", $column, $value),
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
