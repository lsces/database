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

final readonly class PrimaryKey extends ValueObject
{
    /** @var non-empty-list<string> */
    private array $columns;

    /**
     * @param array<string> $columns
     */
    public function __construct(
        array $columns,
        private string|null $name = null,
    ) {
        if (!array_is_list($columns)) {
            throw new InvalidArgumentException('Columns must be a list.');
        }

        if ($columns === []) {
            throw new InvalidArgumentException('Column list must not be empty.');
        }

        $this->columns = $columns;
    }

    /**
     * @return non-empty-list<string>
     */
    #[NoDiscard]
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * The database-assigned constraint name, when known from introspection.
     * Target schemas built by the application do not carry a name.
     */
    #[NoDiscard]
    public function getName(): string|null
    {
        return $this->name;
    }

    #[NoDiscard]
    #[Override]
    protected function isEqualTo(ValueObjectInterface $other): bool
    {
        if (!$other instanceof self) {
            throw new LogicException(message: 'Comparing a value object with a different type is probably an error.');
        }

        return $this->getColumns() === $other->getColumns();
    }
}
