<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Adaptors;

use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Sql;
use NoDiscard;
use Override;
use PDOException;

final readonly class FirebirdAdaptor extends AbstractAdaptor
{
    public const string TABLES_SQL = <<<'ENDSQL'
        SELECT TRIM(RDB$RELATION_NAME)
        FROM RDB$RELATIONS
        WHERE RDB$VIEW_BLR IS NULL AND (RDB$SYSTEM_FLAG IS NULL OR RDB$SYSTEM_FLAG = 0)
        ORDER BY TRIM(RDB$RELATION_NAME)
        ENDSQL;


    public const string COLUMNS_SQL = <<<'ENDSQL'
        SELECT
          TRIM("r"."RDB$FIELD_NAME") AS "name",
          CASE
            WHEN "f"."RDB$FIELD_TYPE" = 8                                THEN 'INTEGER'
            WHEN "f"."RDB$FIELD_TYPE" = 27                               THEN 'DOUBLE'
            WHEN "f"."RDB$FIELD_TYPE" = 35                               THEN 'DATETIME'
            WHEN "f"."RDB$FIELD_TYPE" = 261 AND "f"."RDB$FIELD_SUB_TYPE" = 1 THEN 'TEXT'
            WHEN "f"."RDB$FIELD_TYPE" = 37 THEN 'VARCHAR(' || "f"."RDB$CHARACTER_LENGTH" || ')'
            ELSE 'UNSUPPORTED:' || "f"."RDB$FIELD_TYPE" || "f"."RDB$FIELD_SUB_TYPE"
          END AS "type",
          TRIM("r"."RDB$DEFAULT_SOURCE") AS "default",
          "r"."RDB$NULL_FLAG" = 1 AS "not_null",
          "r"."RDB$IDENTITY_TYPE" IS NOT NULL AS "auto_increment"
        FROM "RDB$RELATION_FIELDS" AS "r"
        JOIN "RDB$FIELDS" AS "f" ON "r"."RDB$FIELD_SOURCE" = "f"."RDB$FIELD_NAME"
        WHERE "r"."RDB$RELATION_NAME" = ?
        ORDER BY "r"."RDB$FIELD_POSITION"
        ENDSQL;


    public const string PRIMARY_KEY_SQL = <<<'ENDSQL'
        SELECT TRIM("s"."RDB$FIELD_NAME")
        FROM "RDB$RELATION_CONSTRAINTS" AS "c"
        JOIN "RDB$INDEX_SEGMENTS" AS "s" ON "c"."RDB$INDEX_NAME" = "s"."RDB$INDEX_NAME"
        WHERE "c"."RDB$RELATION_NAME" = ? AND "c"."RDB$CONSTRAINT_TYPE" = 'PRIMARY KEY'
        ORDER BY "s"."RDB$FIELD_POSITION"
        ENDSQL;

    public const string PRIMARY_KEY_NAME_SQL = <<<'ENDSQL'
        SELECT TRIM("c"."RDB$CONSTRAINT_NAME")
        FROM "RDB$RELATION_CONSTRAINTS" AS "c"
        WHERE "c"."RDB$RELATION_NAME" = ? AND "c"."RDB$CONSTRAINT_TYPE" = 'PRIMARY KEY'
        ENDSQL;


    public const string INDEXES_SQL = <<<'ENDSQL'
        SELECT
          TRIM("i"."RDB$INDEX_NAME") AS "name",
          TRIM("s"."RDB$FIELD_NAME") AS "column",
          "i"."RDB$UNIQUE_FLAG" AS "unique"
        FROM "RDB$INDICES" AS "i"
        JOIN "RDB$INDEX_SEGMENTS" AS "s" ON "i"."RDB$INDEX_NAME" = "s"."RDB$INDEX_NAME"
        LEFT JOIN "RDB$RELATION_CONSTRAINTS" AS "rc"
          ON "rc"."RDB$INDEX_NAME" = "i"."RDB$INDEX_NAME"
          AND "rc"."RDB$CONSTRAINT_TYPE" IN ('PRIMARY KEY', 'FOREIGN KEY')
        WHERE "i"."RDB$SYSTEM_FLAG" = 0 AND "i"."RDB$RELATION_NAME" = ?
          AND "rc"."RDB$CONSTRAINT_NAME" IS NULL
        ORDER BY TRIM("i"."RDB$INDEX_NAME"), "s"."RDB$FIELD_POSITION";
        ENDSQL;

    public const string FOREIGN_KEYS_SQL = <<<'ENDSQL'
        SELECT
          TRIM("fkc"."RDB$CONSTRAINT_NAME") AS "name",
          TRIM("fks"."RDB$FIELD_NAME") AS "column",
          TRIM("pkc"."RDB$RELATION_NAME") AS "foreign_table",
          TRIM("pks"."RDB$FIELD_NAME") AS "foreign_column",
          TRIM("refc"."RDB$UPDATE_RULE") AS "on_update",
          TRIM("refc"."RDB$DELETE_RULE") AS "on_delete"
        FROM "RDB$RELATION_CONSTRAINTS" AS "fkc"
        JOIN "RDB$REF_CONSTRAINTS" AS "refc" ON "fkc"."RDB$CONSTRAINT_NAME" = "refc"."RDB$CONSTRAINT_NAME"
        JOIN "RDB$RELATION_CONSTRAINTS" AS "pkc" ON "refc"."RDB$CONST_NAME_UQ" = "pkc"."RDB$CONSTRAINT_NAME"
        JOIN "RDB$INDEX_SEGMENTS" AS "fks" ON "fkc"."RDB$INDEX_NAME" = "fks"."RDB$INDEX_NAME"
        JOIN "RDB$INDEX_SEGMENTS" AS "pks" ON "pkc"."RDB$INDEX_NAME" = "pks"."RDB$INDEX_NAME"
          AND "fks"."RDB$FIELD_POSITION" = "pks"."RDB$FIELD_POSITION"
        WHERE "fkc"."RDB$RELATION_NAME" = ? AND "fkc"."RDB$CONSTRAINT_TYPE" = 'FOREIGN KEY'
        ORDER BY "fkc"."RDB$CONSTRAINT_NAME", "fks"."RDB$FIELD_POSITION"
        ENDSQL;

    public const string DATETIME_TYPE = 'TIMESTAMP';
    public const string TEXT_TYPE     = 'BLOB SUB_TYPE TEXT';

    #[NoDiscard]
    #[Override]
    public function addColumnSQL(Table $table, ColumnInterface $column): Sql
    {
        return new Sql(sprintf(
            'ALTER TABLE %s ADD %s',
            $this->quote($table->getName()),
            $this->columnDefinition($column),
        ));
    }

    #[NoDiscard]
    #[Override]
    public function dropColumnSQL(Table $table, ColumnInterface $column): Sql
    {
        return new Sql(sprintf(
            'ALTER TABLE %s DROP %s',
            $this->quote($table->getName()),
            $this->quote($column->getName()),
        ));
    }

    #[NoDiscard]
    #[Override]
    public function isConcurrencyError(PDOException $e): bool
    {
        // Firebird legacy SQL code -913 = deadlock/lock conflict
        return parent::isConcurrencyError($e) || $this->isDriverErrorCode($e, [-913]);
    }

    #[NoDiscard]
    #[Override]
    protected function primaryKeyName(string $table): string|null
    {
        $names = $this->connection()->queryColumn(sql: self::PRIMARY_KEY_NAME_SQL, bind_values: [$table]);

        return $names[0] ?? null;
    }

    /**
     * Firebird cannot compute a reseed value in plain DDL, so we use an EXECUTE BLOCK to read the
     * maximum value and restart the identity generator from it.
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
            'EXECUTE BLOCK AS DECLARE VARIABLE mx BIGINT; '
            . 'BEGIN SELECT COALESCE(MAX(%s), 0) FROM %s INTO mx; '
            . "EXECUTE STATEMENT 'ALTER TABLE %s ALTER %s RESTART WITH ' || CAST(mx AS VARCHAR(20)); END",
            $column_name,
            $table_name,
            $table_name,
            $column_name,
        ));
    }
}
