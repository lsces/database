<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Adaptors;

use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Sql;
use NoDiscard;
use Override;

use function sprintf;

final readonly class PostgreSQLAdaptor extends AbstractAdaptor
{
    public const string TABLES_SQL = <<<'ENDSQL'
        SELECT "table_name"
        FROM "information_schema"."tables"
        WHERE "table_schema" = CURRENT_SCHEMA AND "table_type" = 'BASE TABLE'
        ORDER BY "table_name"
        ENDSQL;


    public const string COLUMNS_SQL = <<<'ENDSQL'
        SELECT
          column_name AS "name",
          CASE
            WHEN data_type = 'integer'                     AND numeric_precision = 32       THEN 'INTEGER'
            WHEN data_type = 'double precision'            AND numeric_precision = 53       THEN 'DOUBLE'
            WHEN data_type = 'timestamp without time zone' AND datetime_precision = 6       THEN 'DATETIME'
            WHEN data_type = 'text'                        AND collation_name = 'und-x-icu' THEN 'TEXT'
            WHEN data_type = 'character varying'           AND collation_name = 'und-x-icu'
              THEN CONCAT('VARCHAR(', character_maximum_length , ')')
            ELSE 'UNSUPPORTED'
          END AS "type",
          is_nullable = 'NO' AS "not_null",
          column_default AS "default",
          is_identity = 'YES' AS "auto_increment"
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = CURRENT_SCHEMA AND TABLE_NAME = ?
        ORDER BY ordinal_position
        ENDSQL;


    public const string PRIMARY_KEY_SQL = <<<'ENDSQL'
        SELECT "kcu"."column_name"
        FROM "information_schema"."table_constraints" AS "tc"
        JOIN "information_schema"."key_column_usage" AS "kcu"
        ON "tc"."constraint_schema" = "kcu"."constraint_schema"
        AND "tc"."constraint_name" = "kcu"."constraint_name"
        AND "tc"."table_schema" = "kcu"."table_schema"
        AND "tc"."table_name" = "kcu"."table_name"
        WHERE "tc"."table_schema" = CURRENT_SCHEMA AND "tc"."table_name" = ?
        AND "tc"."constraint_type" = 'PRIMARY KEY'
        ORDER BY "kcu"."ordinal_position"
        ENDSQL;

    public const string PRIMARY_KEY_NAME_SQL = <<<'ENDSQL'
        SELECT "tc"."constraint_name"
        FROM "information_schema"."table_constraints" AS "tc"
        WHERE "tc"."table_schema" = CURRENT_SCHEMA AND "tc"."table_name" = ?
        AND "tc"."constraint_type" = 'PRIMARY KEY'
        ENDSQL;

    public const string INDEXES_SQL = <<<'ENDSQL'
        SELECT
          i.relname AS name,
          a.attname AS column,
          CASE WHEN ix.indisunique THEN 1 ELSE 0 END AS unique
        FROM pg_class t
        JOIN pg_namespace ns ON ns.oid = t.relnamespace
        JOIN pg_index ix ON t.oid = ix.indrelid
        JOIN pg_class i ON i.oid = ix.indexrelid
        JOIN pg_attribute a ON a.attrelid = t.oid
        WHERE t.relname = ? AND ns.nspname = CURRENT_SCHEMA AND a.attnum = ANY(ix.indkey)
          AND NOT ix.indisprimary
        ORDER BY i.relname, array_position(ix.indkey, a.attnum)
        ENDSQL;


    public const string FOREIGN_KEYS_SQL = <<<'ENDSQL'
        SELECT
          "kcu"."constraint_name" AS "name",
          "kcu"."column_name" AS "column",
          "fcu"."table_name" AS "foreign_table",
          "fcu"."column_name" AS "foreign_column",
          "rc"."update_rule" AS "on_update",
          "rc"."delete_rule" AS "on_delete"
        FROM "information_schema"."table_constraints" AS "tc"
        JOIN "information_schema"."key_column_usage" AS "kcu"
        ON "tc"."constraint_schema" = "kcu"."constraint_schema"
        AND "tc"."constraint_name" = "kcu"."constraint_name"
        AND "tc"."table_schema" = "kcu"."table_schema"
        AND "tc"."table_name" = "kcu"."table_name"
        JOIN "information_schema"."referential_constraints" AS "rc"
        ON "kcu"."constraint_schema" = "rc"."constraint_schema"
        AND "kcu"."constraint_name" = "rc"."constraint_name"
        JOIN "information_schema"."key_column_usage" AS "fcu"
        ON "rc"."unique_constraint_schema" = "fcu"."constraint_schema"
        AND "rc"."unique_constraint_name" = "fcu"."constraint_name"
        AND "kcu"."ordinal_position" = "fcu"."ordinal_position"
        WHERE "tc"."table_schema" = CURRENT_SCHEMA AND "tc"."table_name" = ?
        AND "tc"."constraint_type" = 'FOREIGN KEY'
        ORDER BY "kcu"."constraint_name", "kcu"."ordinal_position"
        ENDSQL;

    public const string TEXT_TYPE    = 'TEXT COLLATE "und-x-icu"';
    public const string VARCHAR_TYPE = 'VARCHAR(%d) COLLATE "und-x-icu"';

    #[NoDiscard]
    #[Override]
    protected function primaryKeyName(string $table): string|null
    {
        $names = $this->connection()->queryColumn(sql: self::PRIMARY_KEY_NAME_SQL, bind_values: [$table]);

        return $names[0] ?? null;
    }

    /**
     * After a rebuild copies rows with explicit key values, advance the identity sequence past the maximum.
     */
    #[NoDiscard]
    #[Override]
    protected function reseedIdentitySQL(Table $table): Sql
    {
        $column = $this->autoIncrementColumn(table: $table);

        if ($column === null) {
            return new Sql();
        }

        $table_name  = $this->quote($table->getName());
        $column_name = $this->quote($column->getName());

        return new Sql(sprintf(
            "SELECT setval(pg_get_serial_sequence('%s', '%s'), "
            . "COALESCE((SELECT MAX(%s) FROM %s), 1), (SELECT MAX(%s) FROM %s) IS NOT NULL)",
            $table_name,
            $column->getName(),
            $column_name,
            $table_name,
            $column_name,
            $table_name,
        ));
    }
}
