<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use InvalidArgumentException;
use Override;
use PDOStatement;

final class ArrayStatementCache implements StatementCacheInterface
{
    /** @var array<string, PDOStatement> */
    private array $statements = [];

    public function __construct(private readonly int $capacity = 100)
    {
        if ($capacity < 1) {
            throw new InvalidArgumentException('Statement cache capacity must be positive');
        }
    }

    #[Override]
    public function put(string $sql, PDOStatement $statement): void
    {
        if (isset($this->statements[$sql])) {
            return;
        }

        if (count($this->statements) === $this->capacity) {
            array_shift($this->statements);
        }

        $this->statements[$sql] = $statement;
    }

    #[Override]
    public function take(string $sql): PDOStatement|null
    {
        $statement = $this->statements[$sql] ?? null;

        unset($this->statements[$sql]);

        return $statement;
    }
}
