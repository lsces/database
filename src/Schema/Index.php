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

use function array_slice;

final readonly class Index extends ValueObject
{
    /** @var non-empty-list<string> */
    private array $columns;

    /**
     * @param array<string> $columns
     */
    public function __construct(
        private string $name,
        array $columns,
        private bool $unique,
    ) {
        if (!array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }

        if ($columns === []) {
            throw new InvalidArgumentException('Column list must not be empty.');
        }

        $this->columns = $columns;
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
    public function withPrefix(string $prefix): self
    {
        return new self(
            name: $prefix . $this->name,
            columns: $this->columns,
            unique: $this->unique,
        );
    }

    #[NoDiscard]
    public function withoutPrefix(string $prefix): self
    {
        return new self(
            name: $this->stripPrefix($this->name, $prefix),
            columns: $this->columns,
            unique: $this->unique,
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
    public function isUnique(): bool
    {
        return $this->unique;
    }

    #[NoDiscard]
    public function isNotUnique(): bool
    {
        return !$this->unique;
    }

    #[NoDiscard]
    public function isCoveredBy(self $index): bool
    {
        if ($this->isUnique() && $index->isNotUnique()) {
            return false;
        }

        return $this->columns === array_slice($index->columns, 0, count($this->columns));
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
            $this->isUnique() === $other->isUnique();
    }
}
