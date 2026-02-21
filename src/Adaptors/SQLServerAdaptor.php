<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Adaptors;

use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Sql;
use NoDiscard;
use Override;
use PDOException;

use function sprintf;

final readonly class SQLServerAdaptor extends AbstractAdaptor
{
    public const string TABLES_SQL = <<<'ENDSQL'
        SELECT table_name
        FROM information_schema.tables
        WHERE table_schema = SCHEMA_NAME() AND table_type = 'BASE TABLE'
        ORDER BY table_name
        ENDSQL;


    public const string COLUMNS_SQL = <<<'ENDSQL'
        SELECT
          c.name AS [name],
          CASE
            WHEN c.system_type_id = 56                                                        THEN 'INTEGER'
            WHEN c.system_type_id = 62                                                        THEN 'DOUBLE'
            WHEN c.system_type_id = 42  AND c.scale = 7                                       THEN 'DATETIME'
            WHEN c.system_type_id = 167 AND c.collation_name = 'Latin1_General_100_BIN2_UTF8' THEN
              CASE WHEN c.max_length = -1 THEN 'TEXT' ELSE CONCAT('VARCHAR(', c.max_length , ')') END
            ELSE 'UNSUPPORTED'
          END AS [type],
          CASE WHEN c.is_nullable = 0 THEN 1 ELSE 0 END AS [not_null],
          dc.definition AS [default],
          CASE WHEN c.is_identity = 1 THEN 1 ELSE 0 END AS [auto_increment]
        FROM sys.columns AS c
        JOIN sys.tables  AS t  ON t.object_id = c.object_id
        JOIN sys.schemas AS s  ON s.schema_id = t.schema_id
        LEFT JOIN sys.default_constraints AS dc ON dc.object_id = c.default_object_id
        WHERE s.name = SCHEMA_NAME() AND t.name = ?
        ORDER BY c.column_id
        ENDSQL;


    public const string PRIMARY_KEY_SQL = <<<'ENDSQL'
        SELECT c.name AS [column]
        FROM sys.tables AS t
        JOIN sys.schemas AS s ON s.schema_id = t.schema_id
        JOIN sys.key_constraints AS kc ON kc.parent_object_id = t.object_id AND kc.type = 'PK'
        JOIN sys.index_columns AS ic ON ic.object_id = kc.parent_object_id AND ic.index_id = kc.unique_index_id
        JOIN sys.columns AS c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
        WHERE s.name = SCHEMA_NAME() AND t.name = ?
        ORDER BY ic.key_ordinal
        ENDSQL;

    public const string PRIMARY_KEY_NAME_SQL = <<<'ENDSQL'
        SELECT kc.name AS [name]
        FROM sys.tables AS t
        JOIN sys.schemas AS s ON s.schema_id = t.schema_id
        JOIN sys.key_constraints AS kc ON kc.parent_object_id = t.object_id AND kc.type = 'PK'
        WHERE s.name = SCHEMA_NAME() AND t.name = ?
        ENDSQL;

    public const string INDEXES_SQL = <<<'ENDSQL'
        SELECT
          i.name AS [name],
          c.name AS [column],
          i.is_unique AS [unique]
        FROM sys.indexes i
        JOIN sys.index_columns ic ON i.object_id = ic.object_id AND i.index_id = ic.index_id
        JOIN sys.columns c ON ic.object_id = c.object_id AND ic.column_id = c.column_id
        JOIN sys.tables t ON i.object_id = t.object_id
        JOIN sys.schemas s ON t.schema_id = s.schema_id
        WHERE t.name = ? AND s.name = SCHEMA_NAME() AND ic.is_included_column = 0
          AND i.is_primary_key = 0
        ORDER BY i.name, c.name;
        ENDSQL;

    public const string FOREIGN_KEYS_SQL = <<<'ENDSQL'
        SELECT
          fk.name AS [name],
          pc.name AS [column],
          rt.name AS [foreign_table],
          rc.name AS [foreign_column],
        REPLACE(fk.update_referential_action_desc, '_', ' ') AS [on_update],
        REPLACE(fk.delete_referential_action_desc, '_', ' ') AS [on_delete]
        FROM sys.tables AS pt
        JOIN sys.schemas AS s ON s.schema_id = pt.schema_id
        JOIN sys.foreign_keys AS fk ON fk.parent_object_id = pt.object_id
        JOIN sys.foreign_key_columns AS fkc ON fkc.constraint_object_id = fk.object_id
        JOIN sys.columns AS pc ON pc.object_id = fkc.parent_object_id AND pc.column_id = fkc.parent_column_id
        JOIN sys.tables AS rt ON rt.object_id = fkc.referenced_object_id
        JOIN sys.columns AS rc ON rc.object_id = fkc.referenced_object_id AND rc.column_id = fkc.referenced_column_id
        WHERE s.name = SCHEMA_NAME() AND pt.name = ?
        ORDER BY fk.name, fkc.constraint_column_id
        ENDSQL;

    public const string QUOTE_IDENTIFIER_START = '[';
    public const string QUOTE_IDENTIFIER_END   = ']';

    public const string TEXT_TYPE     = 'VARCHAR(MAX) COLLATE Latin1_General_100_BIN2_UTF8';
    public const string DATETIME_TYPE = 'DATETIME2(7)';
    public const string VARCHAR_TYPE  = 'VARCHAR(%d) COLLATE Latin1_General_100_BIN2_UTF8';

    public const string AUTO_INCREMENT_MODIFIER = 'IDENTITY(1,1)';

    #[NoDiscard]
    #[Override]
    public function dropIndexSQL(Table $table, Index $index): Sql
    {
        return new Sql(sprintf(
            'DROP INDEX %s ON %s',
            $this->quote($index->getName()),
            $this->quote($table->getName()),
        ));
    }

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
    public function alterColumnSQL(
        Table $table,
        ColumnInterface $source_column,
        ColumnInterface $target_column,
    ): Sql {
        // SQL Server uses ALTER COLUMN with type and nullability in one statement.
        $table_name  = $this->quote($table->getName());
        $column_name = $this->quote($target_column->getName());
        $type        = $this->columnType($target_column);
        $null        = $target_column->isNotNull() ? ' NOT NULL' : ' NULL';

        $sql = new Sql(sprintf(
            'ALTER TABLE %s ALTER COLUMN %s %s%s',
            $table_name,
            $column_name,
            $type,
            $null,
        ));

        // Default is handled separately via constraints in SQL Server.
        if ($target_column->getDefault() !== null && $source_column->getDefault() !== $target_column->getDefault()) {
            $default = $this->connection()->quote(
                $target_column->getDefault(),
            );
            $sql = $sql->append(new Sql(sprintf(
                'ALTER TABLE %s ADD DEFAULT %s FOR %s',
                $table_name,
                $default,
                $column_name,
            )));
        }

        return $sql;
    }

    #[NoDiscard]
    #[Override]
    public function isConcurrencyError(PDOException $e): bool
    {
        // SQL Server error 1205 = deadlock victim (SQLSTATE 40001, already caught by parent)
        // SQL Server error 1222 = lock timeout (SQLSTATE HYT00, not caught by parent)
        return parent::isConcurrencyError($e) || $this->isDriverErrorCode($e, [1205, 1222]);
    }

    #[NoDiscard]
    #[Override]
    protected function primaryKeyName(string $table): string|null
    {
        $names = $this->connection()->queryColumn(sql: self::PRIMARY_KEY_NAME_SQL, bind_values: [$table]);

        return $names[0] ?? null;
    }

    /**
     * SQL-Server forbids inserting explicit values into an identity column unless IDENTITY_INSERT is on.
     */
    #[NoDiscard]
    #[Override]
    protected function identityInsertOnSQL(Table $table): Sql
    {
        if ($this->autoIncrementColumn(table: $table) === null) {
            return new Sql();
        }

        return new Sql(sprintf('SET IDENTITY_INSERT %s ON', $this->quote($table->getName())));
    }

    #[NoDiscard]
    #[Override]
    protected function identityInsertOffSQL(Table $table): Sql
    {
        if ($this->autoIncrementColumn(table: $table) === null) {
            return new Sql();
        }

        return new Sql(sprintf('SET IDENTITY_INSERT %s OFF', $this->quote($table->getName())));
    }

    /**
     * Reseed the identity so the next generated value follows the largest value copied back in.
     */
    #[NoDiscard]
    #[Override]
    protected function reseedIdentitySQL(Table $table): Sql
    {
        if ($this->autoIncrementColumn(table: $table) === null) {
            return new Sql();
        }

        return new Sql(sprintf("DBCC CHECKIDENT ('%s', RESEED)", $table->getName()));
    }
}
