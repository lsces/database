<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Adaptors;

use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\Introspection\Metadata\MigrationState;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\VarcharType;
use Fisharebest\Database\Sql;
use NoDiscard;
use Override;
use PDOException;
use UnexpectedValueException;

use function array_map;
use function array_values;
use function count;
use function implode;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sprintf;
use function str_replace;

final readonly class SQLiteAdaptor extends AbstractAdaptor
{
    public const string TABLES_SQL = <<<'ENDSQL'
        SELECT name
        FROM sqlite_master
        WHERE type = 'table' AND name NOT LIKE 'sqlite\_%' ESCAPE '\'
        ORDER BY name
        ENDSQL;


    // @link https://sqlite.org/datatype3.html#determination_of_column_affinity
    // SQLite's column pragma does not expose the AUTOINCREMENT keyword.
    // introspectTable() reads it from the stored CREATE TABLE statement.
    //
    // The WHEN order below mirrors SQLite's own affinity rules, which are applied
    // in order against a substring of the declared type. The '%INT%' test comes
    // first deliberately: SQLite gives any type containing "INT" INTEGER affinity,
    // even oddities such as "POINT" or "FLOATING POINT" (the trailing "INT" wins
    // over "FLOA"). This is documented SQLite behaviour, not a bug.
    public const string COLUMNS_SQL = <<<'ENDSQL'
        SELECT
          "name" AS "name",
          CASE
            WHEN UPPER("type") LIKE '%INT%'      THEN 'INTEGER'
            WHEN UPPER("type") LIKE 'VARCHAR(%)' THEN UPPER("type")
            WHEN UPPER("type") LIKE '%CHAR%'     THEN 'TEXT'
            WHEN UPPER("type") LIKE '%CLOB%'     THEN 'TEXT'
            WHEN UPPER("type") LIKE '%TEXT%'     THEN 'TEXT'
            WHEN UPPER("type") LIKE '%BLOB%'     THEN 'UNSUPPORTED'
            WHEN UPPER("type") LIKE '%REAL%'     THEN 'DOUBLE'
            WHEN UPPER("type") LIKE '%FLOA%'     THEN 'DOUBLE'
            WHEN UPPER("type") LIKE '%DOUB%'     THEN 'DOUBLE'
            WHEN UPPER("type") LIKE '%DATETIME%' THEN 'DATETIME'
            ELSE 'UNSUPPORTED'
          END AS "type",
          "notnull"                        AS "not_null",
          "dflt_value"                     AS "default",
          0                                AS "auto_increment"
        FROM pragma_table_xinfo(?)
        ORDER BY "cid"
        ENDSQL;

    public const string PRIMARY_KEY_SQL = <<<'ENDSQL'
        SELECT "name"
        FROM pragma_table_xinfo(?)
        WHERE "pk" > 0
        ORDER BY "pk"
        ENDSQL;


    public const string INDEXES_SQL = <<<'ENDSQL'
        WITH "ix" AS (
          SELECT "name", "unique"
          FROM pragma_index_list(?)
          WHERE "name" NOT LIKE 'sqlite\_autoindex\_%' ESCAPE '\'
        )
        SELECT "ix"."name", "col"."name" AS "column", "ix"."unique"
        FROM "ix"
        JOIN pragma_index_xinfo("ix"."name") AS "col" ON "col"."key" = 1
        ORDER BY "ix"."name", "col"."seqno"
        ENDSQL;


    /**
     * SQLite does not have names for foreign keys, so create a unique one.
     */
    public const string FOREIGN_KEYS_SQL = <<<'ENDSQL'
        WITH param(tbl) AS (VALUES (?))
        SELECT
          param.tbl || '_fk' || (1 + "id") AS "name",
          "from" AS "column",
          "table" AS "foreign_table",
          "to" AS "foreign_column",
          "on_update",
          "on_delete"
        FROM param
        JOIN pragma_foreign_key_list(param.tbl)
        ORDER BY "id", "seq"
        ENDSQL;

    public const string DATETIME_TYPE           = 'DATETIME';

    #[NoDiscard]
    #[Override]
    protected function introspectTable(string $table): Table
    {
        $result  = parent::introspectTable($table);
        $pk_name = $this->findIntegerPkColumn($result);

        if ($pk_name === null) {
            return $result;
        }

        $create_sql = $this->connection()->queryOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table],
        );

        // Quoted identifiers, string literals and comments can also contain "AUTOINCREMENT".
        $unquoted_sql = preg_replace(
            '/\'(?:\'\'|[^\'])*\'|"(?:\"\"|[^"])*"|`(?:``|[^`])*`|\[[^\]]*\]|--[^\r\n]*|\/\*.*?\*\//s',
            ' ',
            $create_sql,
        );

        if ($unquoted_sql === null) {
            throw new UnexpectedValueException('Invalid SQLite table definition for ' . $table);
        }

        if (preg_match('/\bAUTOINCREMENT\b/i', $unquoted_sql) !== 1) {
            return $result;
        }

        $column = $result->getColumn($pk_name);

        if (!$column instanceof IntegerType) {
            throw new UnexpectedValueException('Invalid SQLite primary key for ' . $table);
        }

        return $result->alterColumn($column->autoIncrement());
    }

    /**
     * SQLite's pragma_foreign_key_list does not expose constraint names.
     * Extract them from the CREATE TABLE SQL stored in sqlite_master.
     *
     * @return list<ForeignKey>
     */
    #[NoDiscard]
    #[Override]
    protected function introspectForeignKeys(string $table): array
    {
        $foreign_keys = parent::introspectForeignKeys($table);

        if ($foreign_keys === []) {
            return [];
        }

        $create_sql = $this->connection()->queryOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table],
        );

        if (preg_match_all('/CONSTRAINT\s+"([^"]+)"\s+FOREIGN\s+KEY/i', $create_sql, $matches) === false) {
            return $foreign_keys;
        }

        $names = $matches[1];
        $fixed = [];

        foreach ($foreign_keys as $index => $fk) {
            $fixed[] = isset($names[$index])
                ? new ForeignKey(
                    name: $names[$index],
                    columns: $fk->getColumns(),
                    foreign_table: $fk->getForeignTable(),
                    foreign_columns: $fk->getForeignColumns(),
                    on_update: $fk->getOnUpdate(),
                    on_delete: $fk->getOnDelete(),
                )
                : $fk;
        }

        return $fixed;
    }

    #[NoDiscard]
    #[Override]
    protected function columnType(ColumnInterface $column): string
    {
        // SQLite requires AUTOINCREMENT after the column-level PRIMARY KEY.
        if ($column instanceof IntegerType) {
            return self::INTEGER_TYPE;
        }

        return parent::columnType($column);
    }

    #[NoDiscard]
    #[Override]
    public function createTableSQL(Table $table): Sql
    {
        $table_name = $this->quote(name: $table->getName());

        // Detect single-column integer PK — requires column-level PRIMARY KEY in SQLite
        // for rowid alias behaviour.  Schema validation guarantees these are auto-increment.
        $integer_pk_column = $this->findIntegerPkColumn($table);

        $table_clauses = [];

        foreach ($table->getColumns() as $column) {
            $def = $this->columnDefinition($column);

            if ($integer_pk_column !== null && $column->getName() === $integer_pk_column) {
                $def .= ' PRIMARY KEY';
                if ($column instanceof IntegerType && $column->isAutoIncrement()) {
                    $def .= ' AUTOINCREMENT';
                }
            }

            $table_clauses[] = $def;
        }

        // Add table-level PK only if not already declared at column level.
        $pk = $table->getPrimaryKey();
        if ($integer_pk_column === null && $pk instanceof PrimaryKey) {
            $table_clauses[] = $this->primaryKeyDefinition(primary_key: $pk);
        }

        foreach ($table->getForeignKeys() as $foreign_key) {
            $table_clauses[] = $this->foreignKeyDefinition(foreign_key: $foreign_key);
        }

        $sql = new Sql(sprintf('CREATE TABLE %s (%s)', $table_name, implode(', ', $table_clauses)));

        foreach ($table->getIndexes() as $index) {
            $sql = $sql->append(sql: $this->createIndexOnTableSql(table: $table, index: $index));
        }

        return $sql;
    }

    private function findIntegerPkColumn(Table $table): string|null
    {
        $pk = $table->getPrimaryKey();

        if (!$pk instanceof PrimaryKey || count($pk->getColumns()) !== 1) {
            return null;
        }

        $pk_col_name = $pk->getColumns()[0];

        foreach ($table->getColumns() as $col) {
            if ($col instanceof IntegerType && $col->getName() === $pk_col_name) {
                return $pk_col_name;
            }
        }

        return null;
    }

    #[NoDiscard]
    #[Override]
    public function alterColumnSQL(
        Table $table,
        ColumnInterface $source_column,
        ColumnInterface $target_column,
    ): Sql {
        // SQLite cannot ALTER COLUMN. Table recreation is handled in alterExistingColumns().
        return new Sql();
    }

    /**
     * SQLite cannot alter column types/defaults/nullability individually.
     * Instead, collect all changes per table and do a single table recreation.
     */
    #[NoDiscard]
    #[Override]
    protected function alterExistingColumns(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $target_table) {
            if (!$source->hasTable($target_table->getName())) {
                continue;
            }

            $source_table     = $source->getTable($target_table->getName());
            $recreated        = $source_table;
            $needs_recreation = false;

            foreach ($target_table->getColumns() as $target_col) {
                if (!$source_table->hasColumn($target_col->getName())) {
                    continue;
                }

                $source_col = $source_table->getColumn($target_col->getName());

                if ($source_col::class === $target_col::class && $source_col->equals($target_col)) {
                    continue;
                }

                if (!$this->columnDiffers($source_col, $target_col)) {
                    continue;
                }

                // In lax mode, a nullable → NOT NULL tightening is deferred while the column still
                // contains NULLs.  If relaxing leaves nothing to change, there is nothing to recreate.
                $apply_col = $this->relaxNotNullForData(
                    state: $state,
                    table: $target_table,
                    source: $source_col,
                    target: $target_col,
                );

                if (!$this->columnDiffers($source_col, $apply_col)) {
                    continue;
                }

                $recreated        = $recreated->alterColumn(column: $apply_col);
                $needs_recreation = true;
            }

            if ($needs_recreation) {
                $sql    = $sql->append($this->recreateTableSQL(source: $source_table, target: $recreated));
                $source = $source->alterTable($recreated);
            }
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $state->primary_key_deferrals,
        );
    }

    #[NoDiscard]
    #[Override]
    public function columnTypeChanged(ColumnInterface $source, ColumnInterface $target): bool
    {
        if ($source::class !== $target::class) {
            return true;
        }

        if ($source instanceof VarcharType && $target instanceof VarcharType) {
            return $source->getLength() !== $target->getLength();
        }

        if ($source instanceof IntegerType && $target instanceof IntegerType) {
            return $source->isAutoIncrement() !== $target->isAutoIncrement();
        }

        return false;
    }

    // Whether a candidate column definition differs from the source in any way SQLite can
    // express — type, default or nullability — and therefore requires a table rebuild.
    private function columnDiffers(ColumnInterface $source, ColumnInterface $candidate): bool
    {
        return $this->columnTypeChanged($source, $candidate)
            || $source->getDefault() !== $candidate->getDefault()
            || $source->isNotNull() !== $candidate->isNotNull();
    }

    #[NoDiscard]
    #[Override]
    public function addNewTables(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        // Collect tables that need creating.
        $new_tables = [];

        foreach ($state->target->getTables() as $table) {
            if (!$source->hasTable($table->getName())) {
                $new_tables[] = $table;
            }
        }

        if ($new_tables !== []) {
            // Sort by FK dependencies so referenced tables are created first.
            $sorted = (new Schema(tables: $new_tables))->sortByForeignKeyDependencies();

            foreach ($sorted->getTables() as $table) {
                // SQLite requires FKs inline in CREATE TABLE.
                // Indexes are added later by addNewIndexes().
                $table_with_fks = new Table(
                    name: $table->getName(),
                    columns: $table->getColumns(),
                    primary_key: $table->getPrimaryKey(),
                    indexes: [],
                    foreign_keys: $table->getForeignKeys(),
                );

                $sql    = $sql->append($this->createTableSQL(table: $table_with_fks));
                $source = $source->addTable($table_with_fks);
            }
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $state->primary_key_deferrals,
        );
    }

    #[NoDiscard]
    #[Override]
    public function addNewForeignKeys(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $target_table) {
            if (!$source->hasTable($target_table->getName())) {
                continue;
            }

            $source_table = $source->getTable($target_table->getName());
            $new_fks      = [];

            foreach ($target_table->getForeignKeys() as $fk) {
                if (!$source_table->hasForeignKey($fk->getName())) {
                    $new_fks[] = $fk;
                }
            }

            if ($new_fks !== []) {
                // Recreate the table with the new FKs added inline.
                $updated_table = $source_table;

                foreach ($new_fks as $fk) {
                    $updated_table = $updated_table->addForeignKey($fk);
                }

                $sql    = $sql->append($this->recreateTableSQL(source: $source_table, target: $updated_table));
                $source = $source->alterTable($updated_table);
            }
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $state->primary_key_deferrals,
        );
    }

    #[NoDiscard]
    #[Override]
    public function dropOldForeignKeys(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($source->getTables() as $source_table) {
            if (!$state->target->hasTable($source_table->getName())) {
                // Table will be dropped entirely — SQLite handles FK clean-up on DROP TABLE.
                continue;
            }

            $target_table = $state->target->getTable($source_table->getName());
            $fks_to_drop  = [];

            foreach ($source_table->getForeignKeys() as $fk) {
                $fk_changed = !$target_table->hasForeignKey($fk->getName())
                    || $target_table->getForeignKey($fk->getName())->notEquals($fk);

                if ($fk_changed) {
                    $fks_to_drop[] = $fk->getName();
                }
            }

            if ($fks_to_drop !== []) {
                // Recreate the table without the dropped FKs.
                $updated_table = $source_table;

                foreach ($fks_to_drop as $fk_name) {
                    $updated_table = $updated_table->dropForeignKey($fk_name);
                }

                $sql    = $sql->append($this->recreateTableSQL(source: $source_table, target: $updated_table));
                $source = $source->alterTable($updated_table);
            }
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $state->primary_key_deferrals,
        );
    }

    #[Override]
    protected function alterPrimaryKeys(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $target_table) {
            if (!$source->hasTable($target_table->getName())) {
                continue;
            }

            $source_table = $source->getTable($target_table->getName());
            $source_pk    = $source_table->getPrimaryKey();
            $target_pk    = $target_table->getPrimaryKey();

            if ($source_pk?->getColumns() === $target_pk?->getColumns()) {
                continue;
            }

            if (!$state->mode->strict_not_null && $target_pk instanceof PrimaryKey) {
                if ($state->primary_key_deferrals[$target_table->getName()] ?? false) {
                    continue;
                }

                if (
                    !isset($state->primary_key_deferrals[$target_table->getName()])
                    && $this->primaryKeyHasNulls(table: $target_table, primary_key: $target_pk)
                ) {
                    continue;
                }
            }

            $updated_table = $target_pk === null
                ? $source_table->dropPrimaryKey()
                : $source_table->setPrimaryKey($target_pk);

            $sql    = $sql->append($this->recreateTableSQL(source: $source_table, target: $updated_table));
            $source = $source->alterTable($updated_table);
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $state->primary_key_deferrals,
        );
    }

    /**
     * Recreate a table by copying data to a temp table, dropping the original,
     * creating it with the new definition, and copying data back.
     */
    #[NoDiscard]
    private function recreateTableSQL(Table $source, Table $target): Sql
    {
        $fn           = fn (ColumnInterface $column): string => $this->quote($column->getName());
        $column_names = array_map(callback: $fn, array: $source->getColumns());
        $columns      = implode(', ', $column_names);
        $temp_name    = $this->quote(name: $source->getName() . '_' . bin2hex(random_bytes(8)));
        $table_name   = $this->quote(name: $source->getName());
        $table_value  = "'" . str_replace("'", "''", $source->getName()) . "'";
        $sequence_name = null;

        $sql1 = new Sql(sprintf('CREATE TEMPORARY TABLE %s AS SELECT %s FROM %s', $temp_name, $columns, $table_name));

        $primary_key_column = $this->findIntegerPkColumn($source);
        $target_key_column  = $this->findIntegerPkColumn($target);

        if (
            $primary_key_column !== null
            && $primary_key_column === $target_key_column
            && $this->autoIncrementColumn($source)?->getName() === $primary_key_column
            && $this->autoIncrementColumn($target)?->getName() === $target_key_column
        ) {
            $sequence_name = $this->quote(name: $source->getName() . '_sequence_' . bin2hex(random_bytes(8)));
            $sql1 = $sql1->append(new Sql(sprintf(
                'CREATE TEMPORARY TABLE %s AS SELECT seq FROM sqlite_sequence WHERE name = %s',
                $sequence_name,
                $table_value,
            )));
        }

        $sql1 = $sql1->append(new Sql(sprintf('DROP TABLE %s', $table_name)));

        $sql2 = $this->createTableSQL(table: $target);

        $sql3 = new Sql(sprintf('INSERT INTO %s (%s) SELECT %s FROM %s', $table_name, $columns, $columns, $temp_name));

        if ($sequence_name !== null) {
            $sql3 = $sql3->append(new Sql(
                sprintf(
                    'INSERT INTO sqlite_sequence (name, seq) SELECT %s, seq FROM %s' .
                    ' WHERE NOT EXISTS (SELECT 1 FROM sqlite_sequence WHERE name = %s)',
                    $table_value,
                    $sequence_name,
                    $table_value,
                ),
                sprintf(
                    'UPDATE sqlite_sequence SET seq = MAX(seq, (SELECT seq FROM %s)) WHERE name = %s' .
                    ' AND EXISTS (SELECT 1 FROM %s)',
                    $sequence_name,
                    $table_value,
                    $sequence_name,
                ),
                sprintf('DROP TABLE %s', $sequence_name),
            ));
        }

        $sql3 = $sql3->append(new Sql(sprintf('DROP TABLE %s', $temp_name)));

        return $sql1->append(sql: $sql2)->append(sql: $sql3);
    }

    #[NoDiscard]
    #[Override]
    public function isConcurrencyError(PDOException $e): bool
    {
        // SQLite maps BUSY/LOCKED to SQLSTATE HY000, so we must check the driver code
        // 5 = SQLITE_BUSY, 6 = SQLITE_LOCKED
        return parent::isConcurrencyError($e) || $this->isDriverErrorCode($e, [5, 6]);
    }
}
