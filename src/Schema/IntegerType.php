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

final readonly class IntegerType extends ValueObject implements ColumnInterface
{
    public function __construct(
        private string $name,
        private int|null $default = null,
        private bool $auto_increment = false,
        private bool $not_null = false,
    ) {
    }

    #[NoDiscard]
    public function default(int $default): self
    {
        return new self(
            name: $this->name,
            default: $default,
            auto_increment: $this->auto_increment,
            not_null: $this->not_null,
        );
    }

    #[NoDiscard]
    #[Override]
    public function notNull(): self
    {
        return new self(
            name: $this->name,
            default: $this->default,
            auto_increment: $this->auto_increment,
            not_null: true,
        );
    }

    #[NoDiscard]
    #[Override]
    public function null(): self
    {
        return new self(
            name: $this->name,
            default: $this->default,
            auto_increment: $this->auto_increment,
            not_null: false,
        );
    }

    #[NoDiscard]
    public function autoIncrement(): self
    {
        return new self(
            name: $this->name,
            default: $this->default,
            auto_increment: true,
            not_null: $this->not_null,
        );
    }

    #[NoDiscard]
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    #[NoDiscard]
    #[Override]
    public function getDefault(): int|null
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
    public function isAutoIncrement(): bool
    {
        return $this->auto_increment;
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
            $this->auto_increment === $other->auto_increment &&
            $this->default === $other->default &&
            $this->not_null === $other->not_null;
    }
}
