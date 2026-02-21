<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use NoDiscard;
use RuntimeException;

use function get_debug_type;
use function sprintf;

/**
 * A row class that captures column values by position via __set().
 * Used internally by selectOne() to extract scalar values from fetchObject().
 *
 * Note: PDO's fetchObject() sets properties before calling the constructor.
 */
final class Pluck
{
    /** @var list<mixed> */
    private array $values = [];

    public function __set(string $name, mixed $value): void
    {
        $this->values[] = $value;
    }

    #[NoDiscard]
    public function value(): bool|float|int|string|null
    {
        $value = $this->values[0] ?? null;

        if ($value === null || is_bool($value) || is_float($value) || is_int($value) || is_string($value)) {
            return $value;
        }

        throw new RuntimeException(sprintf(
            'Expected bool|float|int|string|null for value, got %s',
            get_debug_type($value),
        ));
    }

    #[NoDiscard]
    public function key(): int|string
    {
        $value = $this->values[1] ?? null;

        if (is_int($value) || is_string($value)) {
            return $value;
        }

        throw new RuntimeException(sprintf(
            'Expected int|string for key, got %s',
            get_debug_type($value),
        ));
    }
}
