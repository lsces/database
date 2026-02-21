<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use ArrayIterator;
use IteratorAggregate;
use NoDiscard;
use Override;
use Stringable;
use Traversable;

use function implode;

/**
 * @implements IteratorAggregate<int,string>
 */
final readonly class Sql implements IteratorAggregate, Stringable
{
    /**
     * @var array<int,string>
     */
    private array $sql;

    public function __construct(string ...$sql)
    {
        $this->sql = array_values($sql);
    }

    #[NoDiscard]
    public function append(self $sql): self
    {
        return new self(...$this->sql, ...$sql->sql);
    }

    #[NoDiscard]
    public function prepend(self $sql): self
    {
        return new self(...$sql->sql, ...$this->sql);
    }

    /**
     * @return Traversable<int,string>
     */
    #[NoDiscard]
    #[Override]
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->sql);
    }

    #[NoDiscard]
    #[Override]
    public function __toString(): string
    {
        return implode(';', $this->sql);
    }
}
