<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Adaptors;

use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\Schema\Introspection\Metadata\ColumnData;
use Fisharebest\Database\Schema\Introspection\Metadata\ForeignKeyData;
use Fisharebest\Database\Schema\Introspection\Metadata\IndexData;
use Fisharebest\Database\Schema\Introspection\Metadata\MigrationState;
use Fisharebest\Database\Schema\Introspection\Parser\ParserInterface;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\DatetimeType;
use Fisharebest\Database\Schema\FloatType;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\TextType;
use Fisharebest\Database\Schema\VarcharType;
use Fisharebest\Database\Sql;
use NoDiscard;
use Override;
use PDOException;
use RuntimeException;

use function array_filter;
use function array_map;
use function array_values;
use function bin2hex;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function random_bytes;
use function sprintf;
use function strtr;

abstract readonly class AbstractAdaptor implements AdaptorInterface
{
    public function __construct(
        protected ParserInterface $parser,
        protected ConnectionInterface $connection,
        protected string $prefix = '',
    ) {
    }

    #[NoDiscard]
    #[Override]
    public function connection(): ConnectionInterface
    {
        return $this->connection;
    }

    #[NoDiscard]
    #[Override]
    public function introspectSchema(): Schema
    {
        $tables = $this->connection()->queryColumn(sql: static::TABLES_SQL);
        $tables = array_filter($tables, fn (string $table): bool => str_starts_with($table, $this->prefix));

        return new Schema(tables: array_values(array_map($this->introspectTable(...), $tables)));
    }

    #[NoDiscard]
    #[Override]
    public function hasTable(string $table): bool
    {
        $tables = $this->connection()->queryColumn(sql: static::TABLES_SQL);

        return in_array($this->prefix . $table, $tables, true);
    }

    #[NoDiscard]
    #[Override]
    public function hasColumn(string $table, string $column): bool
    {
        $rows = $this->connection()->queryAll(sql: static::COLUMNS_SQL, bind_values: [$this->prefix . $table]);

        foreach ($rows as $row) {
            if ($row['name'] === $column) {
                return true;
            }
        }

        return false;
    }

    protected function introspectTable(string $table): Table
    {
        // Columns
        $rows        = $this->connection()->queryAll(sql: static::COLUMNS_SQL, bind_values: [$table]);
        $column_data = array_map(static fn (array $row): ColumnData => new ColumnData(row: $row), $rows);
        $columns     = array_map($this->parser->parseColumn(...), $column_data);

        // Primary key
        $pk_columns  = $this->connection()->queryColumn(sql: static::PRIMARY_KEY_SQL, bind_values: [$table]);
        $pk_name     = $pk_columns === [] ? null : $this->primaryKeyName(table: $table);
        $primary_key = $this->parser->parsePrimaryKey($pk_columns, $pk_name);

        // Indexes
        $rows       = $this->connection()->queryAll(sql: static::INDEXES_SQL, bind_values: [$table]);
        $index_data = array_map(static fn (array $row): IndexData => new IndexData(row: $row), $rows);

        // Group columns for composite keys.
        $indexes = [];
        foreach ($index_data as $index_datum) {
            $indexes[$index_datum->name][] = $index_datum;
        }
        $indexes = array_values(array_map($this->parser->parseIndex(...), $indexes));

        // Foreign keys
        $foreign_keys = $this->introspectForeignKeys($table);

        return new Table(
            name: $table,
            columns: $columns,
            primary_key: $primary_key,
            indexes: $indexes,
            foreign_keys: $foreign_keys,
        );
    }

    /**
     * Introspect foreign keys for a table.  Override in subclasses that need
     * special handling (e.g. SQLite, where pragma_foreign_key_list does not
     * expose constraint names).
     *
     * @return list<ForeignKey>
     */
    protected function introspectForeignKeys(string $table): array
    {
        $rows             = $this->connection()->queryAll(sql: static::FOREIGN_KEYS_SQL, bind_values: [$table]);
        $foreign_key_data = array_map(static fn (array $row): ForeignKeyData => new ForeignKeyData(row: $row), $rows);

        // Group columns for composite keys.
        $foreign_keys = [];
        foreach ($foreign_key_data as $foreign_key_datum) {
            $foreign_keys[$foreign_key_datum->name][] = $foreign_key_datum;
        }

        return array_values(array_map($this->parser->parseForeignKey(...), $foreign_keys));
    }

    #[NoDiscard]
    #[Override]
    public function createTableSQL(Table $table): Sql
    {
        // Create the table with inline primary-key and unique indexes.  Then add indexes.  Then add foreign-keys.
        $table_name = $this->quote(name: $table->getName());

        $table_clauses = array_map(callback: $this->columnDefinition(...), array: $table->getColumns());

        if ($table->getPrimaryKey() instanceof PrimaryKey) {
            $table_clauses[] = $this->primaryKeyDefinition(primary_key: $table->getPrimaryKey());
        }

        $sql = new Sql(sprintf('CREATE TABLE %s (%s)', $table_name, implode(', ', $table_clauses)));

        foreach ($table->getIndexes() as $index) {
            $sql = $sql->append(sql: $this->createIndexOnTableSql(table: $table, index: $index));
        }

        foreach ($table->getForeignKeys() as $foreign_key) {
            $sql = $sql->append(sql: $this->createForeignKeyOnTableSql(table: $table, foreign_key: $foreign_key));
        }

        return $sql;
    }

    protected function createForeignKeyOnTableSql(Table $table, ForeignKey $foreign_key): Sql
    {
        $sql = sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) ON UPDATE %s ON DELETE %s',
            $this->quote(name: $table->getName()),
            $this->quote(name: $foreign_key->getName()),
            implode(', ', array_map($this->quote(...), $foreign_key->getColumns())),
            $this->quote(name: $foreign_key->getForeignTable()),
            implode(', ', array_map($this->quote(...), $foreign_key->getForeignColumns())),
            $foreign_key->getOnUpdate()->value,
            $foreign_key->getOnDelete()->value,
        );

        return new Sql($sql);
    }

    protected function createIndexOnTableSql(Table $table, Index $index): Sql
    {
        if ($index->isUnique()) {
            $sql = sprintf(
                'CREATE UNIQUE INDEX %s ON %s (%s)',
                $this->quote(name: $index->getName()),
                $this->quote(name: $table->getName()),
                implode(', ', array_map($this->quote(...), $index->getColumns())),
            );
        } else {
            $sql = sprintf(
                'CREATE INDEX %s ON %s (%s)',
                $this->quote(name: $index->getName()),
                $this->quote(name: $table->getName()),
                implode(', ', array_map($this->quote(...), $index->getColumns())),
            );
        }

        return new Sql($sql);
    }


    protected function columnDefinition(ColumnInterface $column): string
    {
        // Firebird requires the default clause to come before the nullability clause.
        // Other databases accept either order.
        return
            $this->quote(name: $column->getName()) . ' ' .
            $this->columnType(column: $column) .
            $this->columnDefault(column: $column) .
            $this->columnNull(column: $column);
    }

    private function columnNull(ColumnInterface $column): string
    {
        return $column->isNotNull() ? ' NOT NULL' : '';
    }

    protected function columnType(ColumnInterface $column): string
    {
        if ($column instanceof FloatType) {
            return static::FLOATING_POINT_TYPE;
        }

        if ($column instanceof IntegerType) {
            $return = static::INTEGER_TYPE;

            if ($column->isAutoIncrement()) {
                $return .= ' ' . static::AUTO_INCREMENT_MODIFIER;
            }

            return $return;
        }

        if ($column instanceof TextType) {
            return static::TEXT_TYPE;
        }

        if ($column instanceof DatetimeType) {
            return static::DATETIME_TYPE;
        }

        if ($column instanceof VarcharType) {
            return sprintf(static::VARCHAR_TYPE, $column->getLength());
        }

        throw new RuntimeException(sprintf('Unknown column type: %s', $column->getName()));
    }

    private function columnDefault(ColumnInterface $column): string
    {
        $default = $column->getDefault();

        if ($default === null) {
            return '';
        }

        return sprintf(' DEFAULT %s', $this->connection()->quote(value: $default));
    }

    protected function foreignKeyDefinition(ForeignKey $foreign_key): string
    {
        $columns         = array_map($this->quote(...), $foreign_key->getColumns());
        $foreign_columns = array_map($this->quote(...), $foreign_key->getForeignColumns());

        return sprintf(
            'CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) ON UPDATE %s ON DELETE %s',
            $this->quote(name: $foreign_key->getName()),
            implode(', ', $columns),
            $this->quote(name: $foreign_key->getForeignTable()),
            implode(', ', $foreign_columns),
            $foreign_key->getOnUpdate()->value,
            $foreign_key->getOnDelete()->value
        );
    }

    protected function primaryKeyDefinition(PrimaryKey $primary_key): string
    {
        $columns = array_map($this->quote(...), $primary_key->getColumns());

        return sprintf('PRIMARY KEY (%s)', implode(', ', $columns));
    }

    private function quotePart(string $part): string
    {
        $start = static::QUOTE_IDENTIFIER_START;
        $end   = static::QUOTE_IDENTIFIER_END;

        return $start . strtr($part, [$end => $end . $end]) . $end;
    }

    #[NoDiscard]
    #[Override]
    public function quote(string $name): string
    {
        $parts = explode('.', $name);

        return implode('.', array_map($this->quotePart(...), $parts));
    }

    #[NoDiscard]
    #[Override]
    public function migrate(
        Schema $source,
        Schema $target,
        MigrationMode $mode,
    ): Sql {

        // The journey from $source to $target is not always linear.
        // For example, we may need to temporarily delete foreign keys before altering columns.
        // We keep $source updated with the effects of our generated SQL statements.
        $state = new MigrationState(source: $source, target: $target, mode: $mode, sql: new Sql());

        $state = $this->dropOldForeignKeys(state: $state);
        $state = $this->dropOldIndexes(state: $state);
        $state = $this->dropOldTables(state: $state);
        $state = $this->addNewTables(state: $state);
        $state = $this->addNewColumns(state: $state);
        $state = $this->alterExistingColumns(state: $state);
        $state = $this->dropOrphanColumns(state: $state);
        $state = $this->alterPrimaryKeys(state: $state);
        $state = $this->addNewIndexes(state: $state);
        $state = $this->addNewForeignKeys(state: $state);

        return $state->sql;
    }

    // For most databases, we create tables without foreign keys and add them later.
    // This allows us to create chains or cycles of foreign keys.
    #[NoDiscard]
    #[Override]
    public function addNewTables(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $table) {
            if (!$source->hasTable($table->getName())) {
                // Create table without foreign keys — FKs are added in addNewForeignKeys phase.
                $table_without_fks = new Table(
                    name: $table->getName(),
                    columns: $table->getColumns(),
                    primary_key: $table->getPrimaryKey(),
                    indexes: [],
                    foreign_keys: [],
                );
                $sql    = $sql->append($this->createTableSQL(table: $table_without_fks));
                $source = $source->addTable($table_without_fks);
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

    private function dropOldTables(MigrationState $state): MigrationState
    {
        if (!$state->mode->drop_orphan_tables) {
            return $state;
        }

        $source = $state->source;
        $sql    = $state->sql;

        // Drop order is unconstrained here: dropOldForeignKeys() has already removed every foreign
        // key on a dropped table and every inbound foreign key from a kept table, so no constraint
        // can reference a table we are about to drop.  (SQLite does not enforce foreign keys during
        // migrations, so it is likewise unaffected by order.)
        foreach ($source->getTables() as $table) {
            if (!$state->target->hasTable($table->getName())) {
                $sql    = $sql->append(new Sql(sprintf('DROP TABLE %s', $this->quote($table->getName()))));
                $source = $source->dropTable($table->getName());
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
            if ($state->target->hasTable($source_table->getName())) {
                $target_table = $state->target->getTable($source_table->getName());

                foreach ($source_table->getForeignKeys() as $fk) {
                    $fk_changed = !$target_table->hasForeignKey($fk->getName())
                        || $target_table->getForeignKey($fk->getName())->notEquals($fk);

                    if ($fk_changed) {
                        $sql    = $sql->append($this->dropForeignKeySQL(table: $source_table, foreign_key: $fk));
                        $source = $source->replaceTable($source_table->dropForeignKey($fk->getName()));
                        // Re-fetch after altering
                        $source_table = $source->getTable($source_table->getName());
                    }
                }
            } else {
                // Table is being dropped entirely — drop its FKs first.
                foreach ($source_table->getForeignKeys() as $fk) {
                    $sql    = $sql->append($this->dropForeignKeySQL(table: $source_table, foreign_key: $fk));
                    $source = $source->replaceTable($source_table->dropForeignKey($fk->getName()));
                    $source_table = $source->getTable($source_table->getName());
                }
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
    public function dropForeignKeySQL(Table $table, ForeignKey $foreign_key): Sql
    {
        return new Sql(sprintf(
            'ALTER TABLE %s DROP CONSTRAINT %s',
            $this->quote($table->getName()),
            $this->quote($foreign_key->getName()),
        ));
    }

    private function dropOldIndexes(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($source->getTables() as $source_table) {
            if ($state->target->hasTable($source_table->getName())) {
                $target_table = $state->target->getTable($source_table->getName());

                foreach ($source_table->getIndexes() as $index) {
                    $idx_changed = !$target_table->hasIndex($index->getName())
                        || $target_table->getIndex($index->getName())->notEquals($index);

                    if ($idx_changed) {
                        $sql    = $sql->append($this->dropIndexSQL(table: $source_table, index: $index));
                        $source = $source->replaceTable($source_table->dropIndex($index->getName()));
                        $source_table = $source->getTable($source_table->getName());
                    }
                }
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
    public function dropIndexSQL(Table $table, Index $index): Sql
    {
        return new Sql(sprintf('DROP INDEX %s', $this->quote($index->getName())));
    }

    private function addNewColumns(MigrationState $state): MigrationState
    {
        $source                = $state->source;
        $sql                   = $state->sql;
        $primary_key_deferrals = $state->primary_key_deferrals;

        foreach ($state->target->getTables() as $target_table) {
            if ($source->hasTable($target_table->getName())) {
                $source_table = $source->getTable($target_table->getName());

                foreach ($target_table->getColumns() as $column) {
                    if (!$source_table->hasColumn($column->getName())) {
                        // A NOT NULL column with no default cannot be added to a table that
                        // already contains rows, as the existing rows would violate it.
                        $unsafe = $column->isNotNull() && $column->getDefault() === null;
                        $primary_key = $target_table->getPrimaryKey();
                        $is_primary_key_column = $primary_key instanceof PrimaryKey
                            && in_array($column->getName(), $primary_key->getColumns(), true);

                        $defer_not_null = $unsafe
                            && !$state->mode->strict_not_null
                            && !$this->tableIsEmpty($target_table);

                        if ($defer_not_null) {
                            // Lax mode: add the column as nullable and defer tightening to a later run.
                            // We still record the target (NOT NULL) state, so that this same run does not
                            // try to tighten a column that does not yet physically exist in the database.
                            $add_column = $column->null();
                        } else {
                            // Strict mode, an empty table, or a column that is already safe.
                            $add_column = $column;
                        }

                        if ($is_primary_key_column) {
                            $table_name = $target_table->getName();
                            $primary_key_deferrals[$table_name] = ($primary_key_deferrals[$table_name] ?? false)
                                || $defer_not_null;
                        }

                        $sql    = $sql->append($this->addColumnSQL(table: $target_table, column: $add_column));
                        $source = $source->replaceTable($source_table->addColumn($column));
                        $source_table = $source->getTable($target_table->getName());
                    }
                }
            }
        }

        return new MigrationState(
            source: $source,
            target: $state->target,
            mode: $state->mode,
            sql: $sql,
            primary_key_deferrals: $primary_key_deferrals,
        );
    }

    #[NoDiscard]
    #[Override]
    public function addColumnSQL(Table $table, ColumnInterface $column): Sql
    {
        return new Sql(sprintf(
            'ALTER TABLE %s ADD COLUMN %s',
            $this->quote($table->getName()),
            $this->columnDefinition($column),
        ));
    }

    protected function alterExistingColumns(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $target_table) {
            if (!$source->hasTable($target_table->getName())) {
                continue;
            }

            $source_table = $source->getTable($target_table->getName());

            // Collect the columns that have changed, and whether any change needs a table rebuild.
            $changed_columns = [];
            $needs_rebuild   = false;

            foreach ($target_table->getColumns() as $target_col) {
                if (!$source_table->hasColumn($target_col->getName())) {
                    continue;
                }

                $source_col = $source_table->getColumn($target_col->getName());

                if ($source_col::class === $target_col::class && $source_col->equals($target_col)) {
                    continue;
                }

                $changed_columns[] = $target_col;

                if ($this->columnRequiresRebuild(source: $source_col, target: $target_col)) {
                    $needs_rebuild = true;
                }
            }

            if ($changed_columns === []) {
                continue;
            }

            // Some property changes (such as toggling an identity/auto-increment flag) cannot be
            // expressed with ALTER COLUMN on most engines.  When any column needs it, we rebuild the
            // whole table, applying every column change at once.
            if ($needs_rebuild) {
                $recreated = $source_table;

                foreach ($changed_columns as $target_col) {
                    $source_col = $source_table->getColumn($target_col->getName());
                    $apply_col  = $this->relaxNotNullForData(
                        state: $state,
                        table: $target_table,
                        source: $source_col,
                        target: $target_col,
                    );
                    $recreated = $recreated->alterColumn(column: $apply_col);
                }

                $sql    = $sql->append($this->rebuildTableSQL(schema: $source, old: $source_table, new: $recreated));
                $source = $source->replaceTable($recreated);

                continue;
            }

            foreach ($changed_columns as $target_col) {
                $source_col = $source_table->getColumn($target_col->getName());

                // Lax mode: defer a nullable → NOT NULL tightening if the column still contains
                // NULLs.  Apply every other change but keep the column nullable, so the constraint
                // is tightened on a later run once the data is clean.
                $apply_col = $this->relaxNotNullForData(
                    state: $state,
                    table: $target_table,
                    source: $source_col,
                    target: $target_col,
                );

                $sql = $sql->append(
                    $this->alterColumnSQL(
                        table: $target_table,
                        source_column: $source_col,
                        target_column: $apply_col,
                    ),
                );
                $source = $source->replaceTable(
                    $source_table->alterColumn($apply_col),
                );
                $source_table = $source->getTable($target_table->getName());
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

    /**
     * Determine whether a column change can only be applied by rebuilding the table.
     * Adding or removing an identity/auto-increment flag cannot be done with ALTER COLUMN
     * on PostgreSQL, SQL-Server or Firebird, so those engines fall back to a table rebuild.
     * MySQL (MODIFY COLUMN) and SQLite (which always rebuilds) override this.
     */
    protected function columnRequiresRebuild(ColumnInterface $source, ColumnInterface $target): bool
    {
        return $source instanceof IntegerType
            && $target instanceof IntegerType
            && $source->isAutoIncrement() !== $target->isAutoIncrement();
    }

    /**
     * Determine whether a table currently contains any rows.  Used in lax mode to decide
     * whether a new NOT NULL column with no default can be added directly.
     */
    protected function tableIsEmpty(Table $table): bool
    {
        $sql = sprintf('SELECT COUNT(*) FROM %s', $this->quote($table->getName()));

        return $this->connection()->queryOne(sql: $sql) === '0';
    }

    /**
     * Determine whether a column currently contains any NULL values.  Used in lax mode to
     * decide whether a nullable column can safely be tightened to NOT NULL.
     */
    protected function columnHasNulls(Table $table, ColumnInterface $column): bool
    {
        $sql = sprintf(
            'SELECT COUNT(*) FROM %s WHERE %s IS NULL',
            $this->quote($table->getName()),
            $this->quote($column->getName()),
        );

        return $this->connection()->queryOne(sql: $sql) !== '0';
    }

    /**
     * Determine whether a primary key contains NULL values.
     */
    protected function primaryKeyHasNulls(Table $table, PrimaryKey $primary_key): bool
    {
        foreach ($primary_key->getColumns() as $column_name) {
            if ($this->columnHasNulls(table: $table, column: $table->getColumn($column_name))) {
                return true;
            }
        }

        return false;
    }

    /**
     * In lax mode, a nullable column is only tightened to NOT NULL once it contains no NULL
     * values.  When it still contains NULLs, this returns a nullable copy of the target column,
     * so that the tightening is deferred to a later run.  Otherwise the target column is returned
     * unchanged.  In strict mode the target column is always returned unchanged.
     */
    protected function relaxNotNullForData(
        MigrationState $state,
        Table $table,
        ColumnInterface $source,
        ColumnInterface $target,
    ): ColumnInterface {
        if (
            !$state->mode->strict_not_null
            && $target->isNotNull()
            && !$source->isNotNull()
            && $this->columnHasNulls(table: $table, column: $target)
        ) {
            return $target->null();
        }

        return $target;
    }

    /**
     * Rebuild a table by copying its data through a temporary table.  This is the portable way to
     * apply changes that ALTER COLUMN cannot express (for example, toggling an identity column).
     * We copy the data out, drop any inbound foreign keys, drop and recreate the table with the new
     * definition, copy the data back, reseed the identity generator, and restore the foreign keys.
     */
    protected function rebuildTableSQL(Schema $schema, Table $old, Table $new): Sql
    {
        $column_names = array_map(
            fn (ColumnInterface $column): string => $this->quote($column->getName()),
            $old->getColumns(),
        );
        $column_list  = implode(', ', $column_names);

        $old_name  = $this->quote($old->getName());
        $new_name  = $this->quote($new->getName());
        $temp_base = $old->getName() . '_' . bin2hex(random_bytes(8));
        $temp_name = $this->quote($temp_base);

        // The temporary table only stores data, so it has no identity, keys or indexes.
        $temp_columns = array_map(
            static function (ColumnInterface $column): ColumnInterface {
                if ($column instanceof IntegerType && $column->isAutoIncrement()) {
                    return new IntegerType(
                        name: $column->getName(),
                        default: $column->getDefault(),
                        auto_increment: false,
                        not_null: $column->isNotNull(),
                    );
                }

                return $column;
            },
            $old->getColumns(),
        );

        $temp_table = new Table(
            name: $temp_base,
            columns: $temp_columns,
            primary_key: null,
            indexes: [],
            foreign_keys: [],
        );

        // Foreign keys on other tables that reference this one would block DROP TABLE.
        $inbound_foreign_keys = $this->inboundForeignKeys(schema: $schema, table: $old);

        $sql = $this->createTableSQL(table: $temp_table);
        $sql = $sql->append(new Sql(sprintf(
            'INSERT INTO %s (%s) SELECT %s FROM %s',
            $temp_name,
            $column_list,
            $column_list,
            $old_name,
        )));

        foreach ($inbound_foreign_keys as $inbound) {
            $sql = $sql->append($this->dropForeignKeySQL(
                table: $inbound['table'],
                foreign_key: $inbound['foreign_key'],
            ));
        }

        $sql = $sql->append(new Sql(sprintf('DROP TABLE %s', $old_name)));
        $sql = $sql->append($this->createTableSQL(table: $new));

        $sql = $sql->append($this->identityInsertOnSQL(table: $new));
        $sql = $sql->append(new Sql(sprintf(
            'INSERT INTO %s (%s) SELECT %s FROM %s',
            $new_name,
            $column_list,
            $column_list,
            $temp_name,
        )));
        $sql = $sql->append($this->identityInsertOffSQL(table: $new));
        $sql = $sql->append($this->reseedIdentitySQL(table: $new));

        foreach ($inbound_foreign_keys as $inbound) {
            $sql = $sql->append($this->createForeignKeyOnTableSql(
                table: $inbound['table'],
                foreign_key: $inbound['foreign_key'],
            ));
        }

        return $sql->append(new Sql(sprintf('DROP TABLE %s', $temp_name)));
    }

    /**
     * Find the foreign keys on other tables that reference the given table.
     * A self-referencing foreign key is recreated as part of the new table definition, so it is excluded.
     *
     * @return list<array{table: Table, foreign_key: ForeignKey}>
     */
    protected function inboundForeignKeys(Schema $schema, Table $table): array
    {
        $inbound = [];

        foreach ($schema->getTables() as $other_table) {
            if ($other_table->getName() === $table->getName()) {
                continue;
            }

            foreach ($other_table->getForeignKeys() as $foreign_key) {
                if ($foreign_key->getForeignTable() === $table->getName()) {
                    $inbound[] = ['table' => $other_table, 'foreign_key' => $foreign_key];
                }
            }
        }

        return $inbound;
    }

    /**
     * Find the auto-increment column of a table, if it has one.
     */
    protected function autoIncrementColumn(Table $table): IntegerType|null
    {
        foreach ($table->getColumns() as $column) {
            if ($column instanceof IntegerType && $column->isAutoIncrement()) {
                return $column;
            }
        }

        return null;
    }

    /**
     * SQL to allow explicit values to be inserted into an identity column.  Only SQL-Server needs this.
     */
    protected function identityInsertOnSQL(Table $table): Sql
    {
        return new Sql();
    }

    /**
     * SQL to stop allowing explicit values to be inserted into an identity column.  Only SQL-Server needs this.
     */
    protected function identityInsertOffSQL(Table $table): Sql
    {
        return new Sql();
    }

    /**
     * SQL to reseed a table's identity generator to the maximum existing value after a rebuild.
     * Engines with identity columns (PostgreSQL, SQL-Server, Firebird) override this.
     */
    protected function reseedIdentitySQL(Table $table): Sql
    {
        return new Sql();
    }

    /**
     * Generate SQL to alter a column from source definition to target definition.
     * Base implementation uses separate ANSI ALTER statements for each property.
     * MySQL overrides with a single MODIFY COLUMN.
     */
    #[NoDiscard]
    #[Override]
    public function alterColumnSQL(
        Table $table,
        ColumnInterface $source_column,
        ColumnInterface $target_column,
    ): Sql {
        $table_name  = $this->quote($table->getName());
        $column_name = $this->quote($target_column->getName());
        $sql         = new Sql();

        // Type change (different type or different type properties like VARCHAR length).
        if ($this->columnTypeChanged($source_column, $target_column)) {
            $type = $this->columnType($target_column);
            $sql  = $sql->append(new Sql(sprintf(
                'ALTER TABLE %s ALTER COLUMN %s TYPE %s',
                $table_name,
                $column_name,
                $type,
            )));
        }

        // Default change.
        if ($source_column->getDefault() !== $target_column->getDefault()) {
            if ($target_column->getDefault() === null) {
                $sql = $sql->append(new Sql(sprintf(
                    'ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT',
                    $table_name,
                    $column_name,
                )));
            } else {
                $default = $this->connection()->quote($target_column->getDefault());
                $sql     = $sql->append(new Sql(sprintf(
                    'ALTER TABLE %s ALTER COLUMN %s SET DEFAULT %s',
                    $table_name,
                    $column_name,
                    $default,
                )));
            }
        }

        // Nullability change.
        if ($source_column->isNotNull() !== $target_column->isNotNull()) {
            if ($target_column->isNotNull()) {
                $sql = $sql->append(new Sql(sprintf(
                    'ALTER TABLE %s ALTER COLUMN %s SET NOT NULL',
                    $table_name,
                    $column_name,
                )));
            } else {
                $sql = $sql->append(new Sql(sprintf(
                    'ALTER TABLE %s ALTER COLUMN %s DROP NOT NULL',
                    $table_name,
                    $column_name,
                )));
            }
        }

        return $sql;
    }

    /**
     * Determine if the column type has changed (ignoring default/nullability).
     */
    #[NoDiscard]
    #[Override]
    public function columnTypeChanged(
        ColumnInterface $source,
        ColumnInterface $target,
    ): bool {
        if ($source instanceof VarcharType && $target instanceof VarcharType) {
            return $this->varcharTypeChanged($source, $target);
        }

        if ($source instanceof IntegerType && $target instanceof IntegerType) {
            return $this->integerTypeChanged($source, $target);
        }

        return $source::class !== $target::class;
    }

    private function varcharTypeChanged(VarcharType $source, VarcharType $target): bool
    {
        return $source->getLength() !== $target->getLength();
    }

    private function integerTypeChanged(IntegerType $source, IntegerType $target): bool
    {
        return $source->isAutoIncrement() !== $target->isAutoIncrement();
    }

    private function dropOrphanColumns(MigrationState $state): MigrationState
    {
        if (!$state->mode->drop_orphan_columns) {
            return $state;
        }

        $source = $state->source;
        $sql    = $state->sql;

        foreach ($source->getTables() as $source_table) {
            if ($state->target->hasTable($source_table->getName())) {
                $target_table = $state->target->getTable($source_table->getName());

                foreach ($source_table->getColumns() as $column) {
                    if (!$target_table->hasColumn($column->getName())) {
                        $sql    = $sql->append($this->dropColumnSQL(table: $source_table, column: $column));
                        $source = $source->replaceTable($source_table->dropColumn($column->getName()));
                        $source_table = $source->getTable($source_table->getName());
                    }
                }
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
    public function dropColumnSQL(Table $table, ColumnInterface $column): Sql
    {
        return new Sql(sprintf(
            'ALTER TABLE %s DROP COLUMN %s',
            $this->quote($table->getName()),
            $this->quote($column->getName()),
        ));
    }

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

            // No change.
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

            // Drop existing PK if present.
            if ($source_pk instanceof PrimaryKey) {
                $sql = $sql->append(
                    $this->dropPrimaryKeySQL($source_table),
                );
            }

            // Add new PK if present.
            if ($target_pk instanceof PrimaryKey) {
                $columns = implode(
                    ', ',
                    array_map($this->quote(...), $target_pk->getColumns()),
                );
                $sql = $sql->append(new Sql(sprintf(
                    'ALTER TABLE %s ADD PRIMARY KEY (%s)',
                    $this->quote($target_table->getName()),
                    $columns,
                )));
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

    /**
     * Introspect the database-assigned name of a table's primary-key constraint.
     * Engines that can drop the primary key without naming it (e.g. MySQL) or
     * that do not name it at all (e.g. SQLite) return null.  Engines that must
     * reference the constraint by name when dropping it override this.
     */
    protected function primaryKeyName(string $table): string|null
    {
        return null;
    }

    /**
     * Generate SQL to drop the primary key on a table.
     * Uses the introspected constraint name when known, falling back to the
     * PostgreSQL naming convention ({table}_pkey).
     * MySQL overrides with DROP PRIMARY KEY (no name needed).
     */
    #[NoDiscard]
    #[Override]
    public function dropPrimaryKeySQL(Table $table): Sql
    {
        $name            = $table->getPrimaryKey()?->getName() ?? $table->getName() . '_pkey';
        $constraint_name = $this->quote($name);

        return new Sql(sprintf(
            'ALTER TABLE %s DROP CONSTRAINT %s',
            $this->quote($table->getName()),
            $constraint_name,
        ));
    }

    private function addNewIndexes(MigrationState $state): MigrationState
    {
        $source = $state->source;
        $sql    = $state->sql;

        foreach ($state->target->getTables() as $target_table) {
            if ($source->hasTable($target_table->getName())) {
                $source_table = $source->getTable($target_table->getName());

                foreach ($target_table->getIndexes() as $index) {
                    if (!$source_table->hasIndex($index->getName())) {
                        $sql    = $sql->append($this->createIndexOnTableSql(table: $target_table, index: $index));
                        $source = $source->replaceTable($source_table->addIndex($index));
                        $source_table = $source->getTable($target_table->getName());
                    }
                }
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
            if ($source->hasTable($target_table->getName())) {
                $source_table = $source->getTable($target_table->getName());

                foreach ($target_table->getForeignKeys() as $fk) {
                    if (!$source_table->hasForeignKey($fk->getName())) {
                        $sql = $sql->append(
                            $this->createForeignKeyOnTableSql(table: $target_table, foreign_key: $fk),
                        );
                        $source = $source->replaceTable($source_table->addForeignKey($fk));
                        $source_table = $source->getTable($target_table->getName());
                    }
                }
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

    // New NOT NULL columns (without defaults) would block inserts into existing tables.
    // So we add them as nullable first.  After data migration, a second pass with
    // DropOrphanColumns mode can tighten the constraint.

    #[NoDiscard]
    #[Override]
    public function isConcurrencyError(PDOException $e): bool
    {
        $sql_state = (string) $e->getCode();

        // SQLSTATE 40001 = Serialization failure (ANSI standard)
        // SQLSTATE 40P01 = Deadlock detected (PostgreSQL)
        // SQLSTATE 55P03 = Lock not available (PostgreSQL NOWAIT / lock_timeout)
        return in_array($sql_state, ['40001', '40P01', '55P03'], true);
    }

    /**
     * Test whether a PDOException carries one of the given driver-specific error codes.
     * Driver codes live in errorInfo[1] and may surface as an int or a numeric string
     * depending on the driver, so both sides are compared as strings.
     *
     * @param list<int> $codes
     */
    protected function isDriverErrorCode(PDOException $e, array $codes): bool
    {
        $driver_code = $e->errorInfo[1] ?? null;

        if (!is_int($driver_code) && !is_string($driver_code)) {
            return false;
        }

        return in_array((string) $driver_code, array_map(static fn (int $c): string => (string) $c, $codes), true);
    }
}
