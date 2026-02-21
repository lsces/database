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

final readonly class ForeignKey extends ValueObject
{
    /** @var non-empty-list<string> */
    private array $columns;

    /** @var non-empty-list<string> */
    private array $foreign_columns;

    /**
     * @param array<string> $columns
     * @param array<string> $foreign_columns
     */
    public function __construct(
        private string $name,
        array $columns,
        private string $foreign_table,
        array $foreign_columns,
        private Action $on_update = Action::NoAction,
        private Action $on_delete = Action::NoAction,
    ) {
        if (!array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }

        if (!array_is_list($foreign_columns)) {
            throw new InvalidArgumentException('Foreign columns must be a list.');
        }

        if ($columns === []) {
            throw new InvalidArgumentException('Column list must not be empty.');
        }

        if ($foreign_columns === []) {
            throw new InvalidArgumentException('Foreign column list must not be empty.');
        }

        $this->columns = $columns;
        $this->foreign_columns = $foreign_columns;
    }

    #[NoDiscard]
    public function onUpdateCascade(): self
    {
        return new self(
            name: $this->name,
            columns: $this->columns,
            foreign_table: $this->foreign_table,
            foreign_columns: $this->foreign_columns,
            on_update: Action::Cascade,
            on_delete: $this->on_delete
        );
    }

    #[NoDiscard]
    public function onUpdateSetNull(): self
    {
        return new self(
            name: $this->name,
            columns: $this->columns,
            foreign_table: $this->foreign_table,
            foreign_columns: $this->foreign_columns,
            on_update: Action::SetNull,
            on_delete: $this->on_delete
        );
    }

    #[NoDiscard]
    public function onDeleteCascade(): self
    {
        return new self(
            name: $this->name,
            columns: $this->columns,
            foreign_table: $this->foreign_table,
            foreign_columns: $this->foreign_columns,
            on_update: $this->on_update,
            on_delete: Action::Cascade,
        );
    }

    #[NoDiscard]
    public function onDeleteSetNull(): self
    {
        return new self(
            name: $this->name,
            columns: $this->columns,
            foreign_table: $this->foreign_table,
            foreign_columns: $this->foreign_columns,
            on_update: $this->on_update,
            on_delete: Action::SetNull,
        );
    }

    #[NoDiscard]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return non-empty-list<string>
     */
    #[NoDiscard]
    public function getColumns(): array
    {
        return $this->columns;
    }

    #[NoDiscard]
    public function getForeignTable(): string
    {
        return $this->foreign_table;
    }

    /**
     * @return non-empty-list<string>
     */
    #[NoDiscard]
    public function getForeignColumns(): array
    {
        return $this->foreign_columns;
    }

    #[NoDiscard]
    public function getOnUpdate(): Action
    {
        return $this->on_update;
    }

    #[NoDiscard]
    public function getOnDelete(): Action
    {
        return $this->on_delete;
    }

    #[NoDiscard]
    public function withPrefix(string $prefix): self
    {
        return new self(
            name: $prefix . $this->name,
            columns: $this->columns,
            foreign_table: $prefix . $this->foreign_table,
            foreign_columns: $this->foreign_columns,
            on_update: $this->on_update,
            on_delete: $this->on_delete,
        );
    }

    #[NoDiscard]
    public function withoutPrefix(string $prefix): self
    {
        return new self(
            name: $this->stripPrefix($this->name, $prefix),
            columns: $this->columns,
            foreign_table: $this->stripPrefix($this->foreign_table, $prefix),
            foreign_columns: $this->foreign_columns,
            on_update: $this->on_update,
            on_delete: $this->on_delete,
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
    #[Override]
    protected function isEqualTo(ValueObjectInterface $other): bool
    {
        if (!$other instanceof self) {
            throw new LogicException(message: 'Comparing a value object with a different type is probably an error.');
        }

        return
            $this->getName() === $other->getName() &&
            $this->getColumns() === $other->getColumns() &&
            $this->getForeignTable() === $other->getForeignTable() &&
            $this->getForeignColumns() === $other->getForeignColumns() &&
            $this->on_update === $other->on_update &&
            $this->on_delete === $other->on_delete;
    }
}
