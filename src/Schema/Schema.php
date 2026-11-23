<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use Closure;
use Fisharebest\Database\Exceptions\ForeignKeyCycle;
use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;

use function array_filter;
use function array_shift;
use function array_values;
use function sprintf;

final readonly class Schema extends ValueObject
{
    /** @var list<Table> */
    private array $tables;

    /**
     * @param array<Table> $tables
     */
    public function __construct(
        array $tables = [],
    ) {
        if (!array_is_list($tables)) {
            throw new InvalidArgumentException('Tables must be a list.');
        }

        $this->tables = $tables;
    }

    #[NoDiscard]
    public function hasTable(string $name): bool
    {
        foreach ($this->tables as $table) {
            if ($table->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    #[NoDiscard]
    public function getTable(string $name): Table
    {
        foreach ($this->tables as $table) {
            if ($table->getName() === $name) {
                return $table;
            }
        }

        $message = sprintf('Table "%s" does not exist', $name);
        throw new LogicException($message);
    }

    /**
     * @return list<Table>
     */
    #[NoDiscard]
    public function getTables(): array
    {
        return $this->tables;
    }

    #[NoDiscard]
    public function addTable(Table $table): self
    {
        if ($this->hasTable(name: $table->getName())) {
            $message = sprintf('Table "%s" already exists', $table->getName());
            throw new LogicException($message);
        }

        return new self([...$this->tables, $table]);
    }

    #[NoDiscard]
    public function replaceTable(Table $table): self
    {
        if (!$this->hasTable(name: $table->getName())) {
            $message = sprintf('Table "%s" does not exist', $table->getName());
            throw new LogicException($message);
        }

        $tables = [];

        foreach ($this->tables as $tbl) {
            if ($tbl->getName() === $table->getName()) {
                $tables[] = $table;
            } else {
                $tables[] = $tbl;
            }
        }

        return new self(tables: $tables);
    }

    #[NoDiscard]
    public function dropTable(string $name): self
    {
        if (!$this->hasTable(name: $name)) {
            $message = sprintf('Table "%s" does not exist', $name);
            throw new LogicException($message);
        }

        $drop_fn = static fn (Table $table): bool => $table->getName() !== $name;

        return new self(tables: array_values(array_filter($this->tables, $drop_fn)));
    }

    /**
     * Modify an existing table using a callback.
     *
     * @param Closure(Table):Table $callback
     */
    #[NoDiscard]
    public function alterTable(string $name, Closure $callback): self
    {
        $table = $this->getTable($name);

        return $this->replaceTable($callback($table));
    }

    #[NoDiscard]
    public function withPrefix(string $prefix): self
    {
        $tables = array_map(static fn (Table $table): Table => $table->withPrefix(prefix: $prefix), $this->tables);

        return new self(tables: $tables);
    }

    #[NoDiscard]
    public function withoutPrefix(string $prefix): self
    {
        $tables = array_map(static fn (Table $table): Table => $table->withoutPrefix(prefix: $prefix), $this->tables);

        return new self(tables: $tables);
    }

    /**
     * @return array<string, Table>
     */
    #[NoDiscard]
    private function tablesInForeignKeyCycles(): array
    {
        $tables = [];
        foreach ($this->tables as $table) {
            $tables[$table->getName()] = $table;
        }

        do {
            $removed = false;
            foreach ($tables as $table) {
                foreach ($table->getForeignKeys() as $fk) {
                    // Self-referencing FKs are not cycles.
                    if ($fk->getForeignTable() === $table->getName()) {
                        continue;
                    }
                    // Links to another table in the list - keep it.
                    if (isset($tables[$fk->getForeignTable()])) {
                        // Skip to the next table.
                        continue 2;
                    }
                }
                // Doesn't link to another a table with a FK - remove it.
                unset($tables[$table->getName()]);
                $removed = true;
            }
        } while ($removed);

        // Couldn't remove any table - all remaining tables must link to each other in one or more cycles.
        return $tables;
    }

    #[NoDiscard]
    public function sortByForeignKeyDependencies(): self
    {
        $cycles = $this->tablesInForeignKeyCycles();

        if ($cycles !== []) {
            throw new ForeignKeyCycle(tables: array_values($cycles));
        }

        $queue  = $this->tables;
        $sorted = [];

        while ($queue !== []) {
            $table = array_shift($queue);

            foreach ($table->getForeignKeys() as $foreign_key) {
                foreach ($queue as $queued) {
                    if ($foreign_key->getForeignTable() === $queued->getName()) {
                        // This table depends on one that is still in the queue, so move it to the back.
                        $queue[] = $table;
                        continue 3;
                    }
                }
            }

            $sorted[] = $table;
        }

        return new self(tables: $sorted);
    }

    #[NoDiscard]
    #[Override]
    protected function isEqualTo(ValueObjectInterface $other): bool
    {
        if (!$other instanceof self) {
            throw new LogicException(message: 'Comparing a value object with a different type is probably an error.');
        }

        return ValueObject::arrayEquals(array1: $this->getTables(), array2: $other->getTables());
    }
}
