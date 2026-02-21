<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use LogicException;
use NoDiscard;
use Override;

final readonly class VarcharType extends ValueObject implements ColumnInterface
{
    public function __construct(
        private string $name,
        private int $length,
        private string|null $default = null,
        private bool $not_null = false,
    ) {
    }

    #[NoDiscard]
    public function default(string $default): self
    {
        return new self(
            name: $this->name,
            length: $this->length,
            default: $default,
            not_null: $this->not_null,
        );
    }

    #[NoDiscard]
    #[Override]
    public function notNull(): self
    {
        return new self(name: $this->name, length: $this->length, default: $this->default, not_null: true);
    }

    #[NoDiscard]
    #[Override]
    public function null(): self
    {
        return new self(name: $this->name, length: $this->length, default: $this->default, not_null: false);
    }

    #[NoDiscard]
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    #[NoDiscard]
    public function getLength(): int
    {
        return $this->length;
    }

    #[NoDiscard]
    #[Override]
    public function getDefault(): string|null
    {
        return $this->default;
    }

    #[NoDiscard]
    #[Override]
    public function isNotNull(): bool
    {
        return $this->not_null;
    }

    #[NoDiscard]
    #[Override]
    public function isNull(): bool
    {
        return !$this->not_null;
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
            $this->length === $other->length &&
            $this->default === $other->default &&
            $this->not_null === $other->not_null;
    }
}
