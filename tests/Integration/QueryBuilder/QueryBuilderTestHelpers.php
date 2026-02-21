<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\QueryBuilder;

use Fisharebest\Database\DB;

trait QueryBuilderTestHelpers
{
    private static function col(object|null $row, string $column): int|float|string|null
    {
        if ($row === null) {
            return null;
        }

        $values = (array) $row;
        $value  = $values[$column] ?? null;

        if ($value === null || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return '';
    }

    private function seedUsers(bool $charlieHasEmail = true): void
    {
        DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30]);
        DB::query('users')->insert(['name' => 'Bob', 'email' => 'bob@example.com', 'age' => 25]);
        DB::query('users')->insert([
            'name' => 'Charlie',
            'email' => $charlieHasEmail ? 'charlie@example.com' : null,
            'age' => 40
        ]);
    }

    private function seedUsersAndOrders(): void
    {
        $this->seedUsers();
        DB::query('orders')->insert(['user_id' => 1, 'total' => 50.0, 'status' => 'completed']);
        DB::query('orders')->insert(['user_id' => 1, 'total' => 30.0, 'status' => 'pending']);
        DB::query('orders')->insert(['user_id' => 2, 'total' => 10.0, 'status' => 'completed']);
    }

    private function quoteIdentifier(string $name): string
    {
        return DB::connection()->grammar()->wrapColumn($name);
    }
}
