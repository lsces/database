<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use NoDiscard;
use Override;

/**
 * These are created when we are introspecting a table and find a column with an unsupported
 * data-type, collation, generated column, etc.
 */
final readonly class UnsupportedType extends ValueObject implements ColumnInterface
{
    public function __construct(
        private string $name,
        private string $type = '',
        private bool $not_null = false,
    ) {
    }

    #[NoDiscard]
    #[Override]
    public function notNull(): self
    {
        return new self(name: $this->name, type: $this->type, not_null: true);
    }

    #[NoDiscard]
    #[Override]
    public function null(): self
    {
        return new self(name: $this->name, type: $this->type, not_null: false);
    }

    #[NoDiscard]
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    #[NoDiscard]
    public function getType(): string
    {
        return $this->type;
    }

    #[NoDiscard]
    #[Override]
    public function getDefault(): null
    {
        return null;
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

    /**
     * Unknown types are introspected from the database, so — unlike every other value object —
     * a comparison against a known type is legitimate and expected rather than a programming
     * error.  We therefore return false (never equal, never throwing) so that aggregate equality
     * (Table / Schema) over an introspected schema remains usable.  See ValueObject::isEqualTo()
     * for the fail-fast contract this deliberately opts out of.
     */
    #[NoDiscard]
    #[Override]
    protected function isEqualTo(ValueObjectInterface $other): bool
    {
        return false;
    }
}
