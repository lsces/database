<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use InvalidArgumentException;
use LogicException;
use NoDiscard;
use Override;

final readonly class Table extends ValueObject
{
    /** @var list<ColumnInterface> */
    private array $columns;
    /** @var list<Index> */
    private array $indexes;
    /** @var list<ForeignKey> */
    private array $foreign_keys;

    /**
     * @param string                $name
     * @param array<ColumnInterface> $columns
     * @param PrimaryKey|null       $primary_key
     * @param array<Index>           $indexes
     * @param array<ForeignKey>      $foreign_keys
     */
    public function __construct(
        private string $name,
        array $columns,
        private PrimaryKey|null $primary_key,
        array $indexes,
        array $foreign_keys,
    ) {
        if (!array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }

        if (!array_is_list($indexes)) {
            throw new InvalidArgumentException('Indexes must be a list.');
        }

        if (!array_is_list($foreign_keys)) {
            throw new InvalidArgumentException('Foreign keys must be a list.');
        }

        $this->columns = $columns;
        $this->indexes = $indexes;
        $this->foreign_keys = $foreign_keys;
    }

    #[NoDiscard]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return list<ColumnInterface>
     */
    #[NoDiscard]
    public function getColumns(): array
    {
        return $this->columns;
    }

    #[NoDiscard]
    public function getPrimaryKey(): PrimaryKey|null
    {
        return $this->primary_key;
    }

    #[NoDiscard]
    public function setPrimaryKey(PrimaryKey $primary_key): self
    {
        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: $primary_key,
            indexes: $this->indexes,
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function dropPrimaryKey(): self
    {
        if ($this->primary_key === null) {
            $message = sprintf('Table %s does not have a primary key', $this->name);
            throw new LogicException($message);
        }

        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: null,
            indexes: $this->indexes,
            foreign_keys: $this->foreign_keys,
        );
    }

    /**
     * @return list<Index>
     */
    #[NoDiscard]
    public function getIndexes(): array
    {
        return $this->indexes;
    }

    /**
     * @return list<ForeignKey>
     */
    #[NoDiscard]
    public function getForeignKeys(): array
    {
        return $this->foreign_keys;
    }

    #[NoDiscard]
    public function withPrefix(string $prefix): self
    {
        $indexes = array_map(
            static fn (Index $index): Index => $index->withPrefix(prefix: $prefix),
            $this->indexes,
        );

        $foreign_keys = array_map(
            static fn (ForeignKey $fk): ForeignKey => $fk->withPrefix(prefix: $prefix),
            $this->foreign_keys,
        );

        return new self(
            name: $prefix . $this->name,
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: $indexes,
            foreign_keys: $foreign_keys,
        );
    }

    #[NoDiscard]
    public function withoutPrefix(string $prefix): self
    {
        $indexes = array_map(
            static fn (Index $index): Index => $index->withoutPrefix(prefix: $prefix),
            $this->indexes,
        );

        $foreign_keys = array_map(
            static fn (ForeignKey $fk): ForeignKey => $fk->withoutPrefix(prefix: $prefix),
            $this->foreign_keys,
        );

        return new self(
            name: $this->stripPrefix($this->name, $prefix),
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: $indexes,
            foreign_keys: $foreign_keys,
        );
    }

    #[NoDiscard]
    private function stripPrefix(string $value, string $prefix): string
    {
        if ($prefix !== '' && str_starts_with($value, $prefix)) {
            return substr($value, strlen($prefix));
        }

        return $value;
    }

    #[NoDiscard]
    public function hasColumn(string $name): bool
    {
        foreach ($this->columns as $column) {
            if ($column->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    #[NoDiscard]
    public function getColumn(string $name): ColumnInterface
    {
        foreach ($this->columns as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }

        $message = sprintf('Column %s does not exist on %s', $name, $this->name);
        throw new LogicException($message);
    }

    #[NoDiscard]
    public function addColumn(ColumnInterface $column): self
    {
        if ($this->hasColumn(name: $column->getName())) {
            $message = sprintf('Column %s already exists on %s', $column->getName(), $this->name);
            throw new LogicException($message);
        }

        return new self(
            name: $this->name,
            columns: [...$this->columns, $column],
            primary_key: $this->primary_key,
            indexes: $this->indexes,
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function alterColumn(ColumnInterface $column): self
    {
        if (!$this->hasColumn(name: $column->getName())) {
            $message = sprintf('Column %s does not exist on %s', $column->getName(), $this->name);
            throw new LogicException($message);
        }

        $columns = [];

        foreach ($this->columns as $col) {
            if ($col->getName() === $column->getName()) {
                $columns[] = $column;
            } else {
                $columns[] = $col;
            }
        }

        return new self(
            name: $this->name,
            columns: $columns,
            primary_key: $this->primary_key,
            indexes: $this->indexes,
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function dropColumn(string $name): self
    {
        if (!$this->hasColumn(name: $name)) {
            $message = sprintf('Column %s does not exist on %s', $name, $this->name);
            throw new LogicException($message);
        }

        $drop_fn = static fn (ColumnInterface $column): bool => $column->getName() !== $name;

        return new self(
            name: $this->name,
            columns: array_values(array_filter($this->columns, $drop_fn)),
            primary_key: $this->primary_key,
            indexes: $this->indexes,
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function hasIndex(string $name): bool
    {
        foreach ($this->indexes as $index) {
            if ($index->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    #[NoDiscard]
    public function getIndex(string $name): Index
    {
        foreach ($this->indexes as $index) {
            if ($index->getName() === $name) {
                return $index;
            }
        }

        $message = sprintf('Index %s does not exist on %s', $name, $this->name);
        throw new LogicException($message);
    }

    #[NoDiscard]
    public function addIndex(Index $index): self
    {
        if ($this->hasIndex(name: $index->getName())) {
            $message = sprintf('Index %s already exists on %s', $index->getName(), $this->name);
            throw new LogicException($message);
        }

        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: [...$this->indexes, $index],
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function dropIndex(string $name): self
    {
        if (!$this->hasIndex(name: $name)) {
            $message = sprintf('Index %s does not exist on %s', $name, $this->name);
            throw new LogicException($message);
        }

        $drop_fn = static fn (Index $index): bool => $index->getName() !== $name;

        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: array_values(array_filter($this->indexes, $drop_fn)),
            foreign_keys: $this->foreign_keys,
        );
    }

    #[NoDiscard]
    public function hasForeignKey(string $name): bool
    {
        foreach ($this->foreign_keys as $foreign_key) {
            if ($foreign_key->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    #[NoDiscard]
    public function getForeignKey(string $name): ForeignKey
    {
        foreach ($this->foreign_keys as $foreign_key) {
            if ($foreign_key->getName() === $name) {
                return $foreign_key;
            }
        }

        $message = sprintf('Foreign key %s does not exist on %s', $name, $this->name);
        throw new LogicException($message);
    }

    #[NoDiscard]
    public function addForeignKey(ForeignKey $foreign_key): self
    {
        if ($this->hasForeignKey(name: $foreign_key->getName())) {
            $message = sprintf('Foreign key %s already exists on %s', $foreign_key->getName(), $this->name);
            throw new LogicException($message);
        }

        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: $this->indexes,
            foreign_keys: [...$this->foreign_keys, $foreign_key],
        );
    }

    #[NoDiscard]
    public function dropForeignKey(string $name): self
    {
        if (!$this->hasForeignKey(name: $name)) {
            $message = sprintf('Foreign key %s does not exist on %s', $name, $this->name);
            throw new LogicException($message);
        }

        $drop_fn = static fn (ForeignKey $foreign_key): bool => $foreign_key->getName() !== $name;

        return new self(
            name: $this->name,
            columns: $this->columns,
            primary_key: $this->primary_key,
            indexes: $this->indexes,
            foreign_keys: array_values(array_filter($this->foreign_keys, $drop_fn)),
        );
    }

    #[NoDiscard]
    #[Override]
    protected function isEqualTo(ValueObjectInterface $other): bool
    {
        if (!$other instanceof self) {
            throw new LogicException(message: 'Comparing a value object with a different type is probably an error.');
        }

        return
            $this->name === $other->name &&
            $this->primary_key?->getColumns() === $other->primary_key?->getColumns() &&
            ValueObject::arrayEquals(array1: $this->getColumns(), array2: $other->getColumns()) &&
            ValueObject::arrayEquals(array1: $this->getIndexes(), array2: $other->getIndexes()) &&
            ValueObject::arrayEquals(array1: $this->getForeignKeys(), array2: $other->getForeignKeys());
    }
}
