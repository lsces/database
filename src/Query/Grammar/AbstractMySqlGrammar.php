<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Grammar;

use Closure;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Query\CompiledQuery;
use Fisharebest\Database\Query\Expression;
use Fisharebest\Database\Query\QueryBuilder;
use NoDiscard;
use Override;

/**
 * Shared grammar for MySQL and MariaDB — backtick quoting, GROUP_CONCAT, REGEXP, ON DUPLICATE KEY.
 */
abstract readonly class AbstractMySqlGrammar extends AbstractSqlGrammar
{
    /**
     * MySQL/MariaDB do not support transactional DDL — DDL causes an implicit commit.
     *
     * @param Closure(): void $callback
     */
    #[Override]
    public function transactionDDL(ConnectionInterface $connection, Closure $callback): void
    {
        $callback();
    }

    #[NoDiscard]
    #[Override]
    public function quoteIdentifier(string $value): string
    {
        return sprintf('`%s`', str_replace('`', '``', $value));
    }

    /**
     * @param array<string> $parts
     */
    #[NoDiscard]
    #[Override]
    public function compileConcat(array $parts): string
    {
        return sprintf('CONCAT(%s)', implode(', ', $parts));
    }

    #[NoDiscard]
    #[Override]
    public function compileGroupConcat(string $column, string $separator = ','): string
    {
        return sprintf("GROUP_CONCAT(%s SEPARATOR '%s')", $column, str_replace("'", "''", $separator));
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

        return new CompiledQuery($compiled->sql . ' LIMIT ?', [...$compiled->bindings, $limit]);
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
        return $this->compileConflictInsertOrUpdate($query, $key_values, $insert_values, $update_values, false);
    }
}
