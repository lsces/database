<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use Fisharebest\Database\Exceptions\InvalidSchema;
use Fisharebest\Database\Schema\Action;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\ForeignKey;
use Fisharebest\Database\Schema\Index;
use Fisharebest\Database\Schema\IntegerType;
use Fisharebest\Database\Schema\PrimaryKey;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\VarcharType;
use NoDiscard;

use function array_map;
use function array_slice;
use function array_unique;
use function count;
use function implode;
use function sprintf;
use function str_split;

final readonly class Validator
{
    private const int    NAME_MAX_LENGTH = 31;
    private const string NAME_CHARACTERS =
        'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-_+$# ';

    public function validateSchema(Schema $schema): void
    {
        $this->checkTableNamesAreUnique(schema: $schema);
        $this->checkIndexNamesAreUnique(schema: $schema);

        foreach ($schema->getTables() as $table) {
            $this->validateTable(table: $table, schema: $schema);
        }
    }

    public function validateTable(Table $table, Schema $schema): void
    {
        $this->validateName(name: $table->getName(), message: 'Table ');

        foreach ($table->getColumns() as $column) {
            $this->validateColumn(column: $column, table: $table);
        }

        $primary_key = $table->getPrimaryKey();

        if ($primary_key !== null) {
            $this->validatePrimaryKey(primary_key: $primary_key, table: $table);
        }

        foreach ($table->getIndexes() as $index) {
            $this->validateIndex(index: $index, table: $table);
        }

        foreach ($table->getIndexes() as $ix1) {
            foreach ($table->getIndexes() as $ix2) {
                if ($ix1 !== $ix2 && $ix1->isCoveredBy(index: $ix2)) {
                    $message = sprintf(
                        'Index "%s"."%s" is a prefix of "%s".',
                        $table->getName(),
                        $ix1->getName(),
                        $ix2->getName(),
                    );
                    throw new InvalidSchema(message: $message);
                }
            }
        }

        foreach ($table->getForeignKeys() as $foreign_key) {
            if ($schema->hasTable($foreign_key->getForeignTable())) {
                $foreign_table = $schema->getTable($foreign_key->getForeignTable());
                $this->validateForeignKey(foreign_key: $foreign_key, table: $table, foreign_table: $foreign_table);
            } else {
                $message = sprintf(
                    'Foreign key "%s"."%s" references non-existent table "%s".',
                    $table->getName(),
                    $foreign_key->getName(),
                    $foreign_key->getForeignTable(),
                );
                throw new InvalidSchema(message: $message);
            }

            $fk_columns = $foreign_key->getColumns();

            if (!$this->hasBackingIndex($table, $fk_columns)) {
                throw new InvalidSchema(sprintf(
                    'Table "%s": foreign key "%s" on column(s) %s must have a backing index',
                    $table->getName(),
                    $foreign_key->getName(),
                    implode(', ', array_map(static fn (string $col): string => '"' . $col . '"', $fk_columns)),
                ));
            }
        }
    }

    public function validateColumn(ColumnInterface $column, Table $table): void
    {
        $this->validateName(
            name: $column->getName(),
            message: sprintf('Column "%s"."%s": ', $table->getName(), $column->getName()),
        );

        if ($column instanceof VarcharType) {
            // VARCHAR columns must have a length, and it must be greater than zero.
            // Firebird has a limit of 32,767 bytes, which for UTF8 means 8191 characters.
            // SQL-Server has a limit of 8000 bytes, which for UTF8 means 2000 characters.
            if ($column->getLength() < 1 || $column->getLength() > 2000) {
                $message = sprintf(
                    'Column "%s"."%s": Varchar length %d is not between 1 and 2000.',
                    $table->getName(),
                    $column->getName(),
                    $column->getLength(),
                );
                throw new InvalidSchema(message: $message);
            }
        }
    }

    public function validatePrimaryKey(PrimaryKey $primary_key, Table $table): void
    {
        $this->checkNamesAreUnique(
            names: $primary_key->getColumns(),
            message: sprintf('Primary key on "%s" has duplicate columns: ', $table->getName()),
        );

        $this->validateNameList(
            names: $primary_key->getColumns(),
            message: sprintf('Primary key on "%s": ', $table->getName()),
        );

        $this->checkColumnsExistOnTable(
            names: $primary_key->getColumns(),
            table: $table,
            message: sprintf('Primary key on "%s": ', $table->getName()),
        );

        if (count($primary_key->getColumns()) === 1) {
            $pk_col_name = $primary_key->getColumns()[0];

            if ($table->hasColumn($pk_col_name)) {
                $column = $table->getColumn($pk_col_name);

                if ($column instanceof IntegerType && !$column->isAutoIncrement()) {
                    throw new InvalidSchema(sprintf(
                        'Table "%s": single-column integer primary key "%s" must be auto-increment',
                        $table->getName(),
                        $pk_col_name,
                    ));
                }
            }
        }
    }

    public function validateIndex(Index $index, Table $table): void
    {
        // Indexes have a maximum size, in bytes.
        // Firebird 1/4 of the page size
        // SQLite ~2000 bytes
        // MySQL 5.7+ has an index limit of 3072 bytes (768 UTF8 chars).
        // Postgres has an index limit of 2712 bytes (678 UTF8 chars).
        // SQL-Server has an index limit of 900 bytes
        // SQL-Server has a row limit of 8060 bytes
        $this->validateName(
            name: $index->getName(),
            message: sprintf('Index "%s"."%s": ', $table->getName(), $index->getName()),
        );

        $this->checkNamesAreUnique(
            names: $index->getColumns(),
            message: sprintf(
                'Index "%s"."%s" has duplicate columns: ',
                $table->getName(),
                $index->getName(),
            ),
        );

        $this->validateNameList(
            names: $index->getColumns(),
            message: sprintf('Index "%s"."%s": ', $table->getName(), $index->getName()),
        );

        $this->checkColumnsExistOnTable(
            names: $index->getColumns(),
            table: $table,
            message: sprintf('Index "%s"."%s": ', $table->getName(), $index->getName()),
        );
    }

    public function validateForeignKey(ForeignKey $foreign_key, Table $table, Table $foreign_table): void
    {
        $this->validateName(
            name: $foreign_key->getName(),
            message: sprintf('Foreign key "%s"."%s": ', $table->getName(), $foreign_key->getName()),
        );

        $this->checkNamesAreUnique(
            names: $foreign_key->getColumns(),
            message: sprintf(
                'Foreign key "%s"."%s" has duplicate columns: ',
                $table->getName(),
                $foreign_key->getName(),
            ),
        );

        $this->validateNameList(
            names: $foreign_key->getColumns(),
            message: sprintf('Foreign key "%s"."%s": ', $table->getName(), $foreign_key->getName()),
        );

        $this->checkColumnsExistOnTable(
            names: $foreign_key->getColumns(),
            table: $table,
            message: sprintf('Foreign key "%s"."%s": ', $table->getName(), $foreign_key->getName()),
        );

        $this->checkNamesAreUnique(
            names: $foreign_key->getForeignColumns(),
            message: sprintf(
                'Foreign key "%s"."%s" references duplicate columns: ',
                $table->getName(),
                $foreign_key->getName(),
            ),
        );

        $this->validateNameList(
            names: $foreign_key->getForeignColumns(),
            message: sprintf('Foreign key "%s"."%s": ', $table->getName(), $foreign_key->getName()),
        );

        $this->checkColumnsExistOnTable(
            names: $foreign_key->getForeignColumns(),
            table: $foreign_table,
            message: sprintf('Foreign key "%s"."%s": ', $table->getName(), $foreign_key->getName()),
        );

        // SQL Server does not allow CASCADE or SET NULL on self-referencing foreign keys.
        if ($foreign_key->getForeignTable() === $table->getName()) {
            $this->checkSelfReferencingAction(
                action: $foreign_key->getOnDelete(),
                table: $table,
                foreign_key: $foreign_key,
                clause: 'ON DELETE',
            );
            $this->checkSelfReferencingAction(
                action: $foreign_key->getOnUpdate(),
                table: $table,
                foreign_key: $foreign_key,
                clause: 'ON UPDATE',
            );
        }
    }

    public function validateName(string $name, string $message): void
    {
        $invalid = array_diff(mb_str_split($name), str_split(self::NAME_CHARACTERS));

        if ($invalid !== []) {
            $chars   = implode('', array_unique($invalid));
            $message .= sprintf('"%s" contains invalid characters (%s).', $name, $chars);
            throw new InvalidSchema(message: $message);
        }

        if (strlen($name) > self::NAME_MAX_LENGTH) {
            $message .= sprintf('"%s" is longer than %d characters.', $name, self::NAME_MAX_LENGTH);
            throw new InvalidSchema(message: $message);
        }
    }

    /**
     * @param array<int, string> $names
     */
    private function validateNameList(array $names, string $message): void
    {
        foreach ($names as $name) {
            $this->validateName(name: $name, message: $message);
        }
    }

    /**
     * @param array<int, string> $names
     */
    private function checkNamesAreUnique(array $names, string $message): void
    {
        $seen = [];

        foreach ($names as $name) {
            $lower = strtolower($name);

            if (array_key_exists($lower, $seen)) {
                $message .= sprintf('"%s" and "%s".', $seen[$lower], $name);
                throw new InvalidSchema(message: $message);
            }

            $seen[$lower] = $name;
        }
    }

    /**
     * @param array<int, string> $names
     */
    private function checkColumnsExistOnTable(array $names, Table $table, string $message): void
    {
        $columns = array_map(
            static fn (ColumnInterface $column): string => $column->getName(),
            $table->getColumns(),
        );

        foreach ($names as $name) {
            if (!in_array($name, $columns, true)) {
                $message .= sprintf('column "%s" does not exist.', $name);
                throw new InvalidSchema(message: $message);
            }
        }
    }

    // Some databases (PostgreSQL, Oracle, Firebird) require index names to be
    // unique across the entire schema, not just within a single table.
    private function checkIndexNamesAreUnique(Schema $schema): void
    {
        $indexes = [];

        foreach ($schema->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $name = $index->getName();
                $lower = strtolower($name);

                if (array_key_exists($lower, $indexes)) {
                    $message = sprintf(
                        'Schema contains duplicate index names: "%s"."%s" and "%s"."%s".',
                        $indexes[$lower][0],
                        $indexes[$lower][1],
                        $table->getName(),
                        $name,
                    );
                    throw new InvalidSchema(message: $message);
                }

                $indexes[$lower] = [$table->getName(), $name];
            }
        }
    }

    private function checkTableNamesAreUnique(Schema $schema): void
    {
        $tables = [];

        foreach ($schema->getTables() as $table) {
            $name = $table->getName();
            $lower = strtolower($name);

            if (array_key_exists($lower, $tables)) {
                $message = sprintf('Schema contains duplicate tables: "%s" and "%s".', $tables[$lower], $name);
                throw new InvalidSchema(message: $message);
            }

            $tables[$lower] = $table->getName();
        }
    }

    /**
     * @param list<string> $fk_columns
     */
    #[NoDiscard]
    private function hasBackingIndex(Table $table, array $fk_columns): bool
    {
        $primary_key = $table->getPrimaryKey();

        if (
            $primary_key !== null
            && array_slice($primary_key->getColumns(), 0, count($fk_columns)) === $fk_columns
        ) {
            return true;
        }

        foreach ($table->getIndexes() as $index) {
            $index_columns = $index->getColumns();

            if (array_slice($index_columns, 0, count($fk_columns)) === $fk_columns) {
                return true;
            }
        }

        return false;
    }

    private function checkSelfReferencingAction(
        Action $action,
        Table $table,
        ForeignKey $foreign_key,
        string $clause,
    ): void {
        if ($action === Action::Cascade || $action === Action::SetNull || $action === Action::SetDefault) {
            throw new InvalidSchema(sprintf(
                'Table "%s": self-referencing foreign key "%s" must not use %s %s',
                $table->getName(),
                $foreign_key->getName(),
                $clause,
                $action->value,
            ));
        }
    }
}
