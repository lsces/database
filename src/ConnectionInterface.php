<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database;

use Closure;
use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\Query\Grammar\GrammarInterface;
use Generator;
use stdClass;

/**
 * Interface for query-database connections.
 * Allows mocking in unit tests while keeping the real Connection final.
 */
interface ConnectionInterface
{
    /**
     * @template T of object
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return array<int, T>
     */
    public function select(string $sql, array $bindings = [], string $class = stdClass::class): array;

    /**
     * @template T of object
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return T|null
     */
    public function selectRow(string $sql, array $bindings = [], string $class = stdClass::class): object|null;

    /**
     * @param list<float|int|string|null> $bindings
     */
    public function selectOne(string $sql, array $bindings = []): bool|float|int|string|null;

    /**
     * @template T of object
     * @param list<float|int|string|null> $bindings
     * @param class-string<T>             $class
     *
     * @return Generator<int, T>
     */
    public function selectCursor(string $sql, array $bindings = [], string $class = stdClass::class): Generator;

    /**
     * @param list<float|int|string|null> $bindings
     */
    public function insert(string $sql, array $bindings = []): void;

    /**
     * @param list<float|int|string|null> $bindings
     *
     * @return int Affected rows
     */
    public function update(string $sql, array $bindings = []): int;

    /**
     * @param list<float|int|string|null> $bindings
     *
     * @return int Affected rows
     */
    public function delete(string $sql, array $bindings = []): int;

    public function exec(string $sql): int;

    public function lastInsertId(): int;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;

    /**
     * @template T
     * @param Closure(): T $callback
     *
     * @return T
     */
    public function transaction(Closure $callback, int $attempts = 1): mixed;

    public function driver(): Driver;

    public function grammar(): GrammarInterface;

    public function prefix(): string;

    public function adaptor(): AdaptorInterface;

    public function quote(float|int|string|null $value): string;

    /**
     * @param list<float|int|string> $bind_values
     */
    public function queryOne(string $sql, array $bind_values = []): string;

    /**
     * @param list<float|int|string> $bind_values
     *
     * @return list<string>
     */
    public function queryColumn(string $sql, array $bind_values = []): array;

    /**
     * @param list<float|int|string|null> $bind_values
     *
     * @return list<array<float|int|string|null>>
     */
    public function queryAll(string $sql, array $bind_values = []): array;
}
