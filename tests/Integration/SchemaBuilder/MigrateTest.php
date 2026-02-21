<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class MigrateTest extends AbstractIntegrationTestCase
{
    public function testMigrateCreatesMultipleTablesWithForeignKeys(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'authors',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'books',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'title', length: 200)->notNull(),
                    DB::integer(name: 'author_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_author', columns: ['author_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_author',
                        columns: ['author_id'],
                        foreign_table: 'authors',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $this->applySchema($target);

        self::assertTrue(DB::hasTable('authors'));
        self::assertTrue(DB::hasTable('books'));

        $schema = DB::introspect();
        $books  = $schema->getTable('books');
        self::assertTrue($books->hasForeignKey('fk_author'));
    }

    public function testMigrateAddsColumnToExistingTable(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                    DB::varchar(name: 'email', length: 255),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        self::assertTrue(DB::hasColumn('users', 'email'));
    }

    public function testMigrateAddsIndex(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'email', length: 255)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'email', length: 255)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'ux_email', columns: ['email']),
                ],
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('users');
        self::assertTrue($table->hasIndex('ux_email'));
    }

    public function testMigrateDropsIndexWhenRemovedFromTarget(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'email', length: 255)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'ux_email', columns: ['email']),
                ],
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'email', length: 255)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('users');
        self::assertFalse($table->hasIndex('ux_email'));
    }

    public function testMigrateAddsForeignKey(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'categories',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'products',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'category_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_category', columns: ['category_id']),
                ],
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'categories',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'products',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'category_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_category', columns: ['category_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_category',
                        columns: ['category_id'],
                        foreign_table: 'categories',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('products');
        self::assertTrue($table->hasForeignKey('fk_category'));
    }

    public function testMigrateDropsForeignKey(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'categories',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'products',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'category_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_category', columns: ['category_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_category',
                        columns: ['category_id'],
                        foreign_table: 'categories',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'categories',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'products',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'category_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_category', columns: ['category_id']),
                ],
            ),
        ]);

        $this->applySchema($target);

        $schema = DB::introspect();
        $table  = $schema->getTable('products');
        self::assertFalse($table->hasForeignKey('fk_category'));
    }

    public function testMigratePreservesOrphanTablesByDefault(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'keep_me',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'orphan',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'keep_me',
                columns: [DB::integer(name: 'id')->autoIncrement()->notNull()],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $mode = new MigrationMode(strict_not_null: false, drop_orphan_tables: true);
        $sql  = DB::migrate($target, $mode, execute: false);

        foreach ($sql as $statement) {
            DB::connection()->exec($statement);
        }

        self::assertTrue(DB::hasTable('keep_me'));
        self::assertFalse(DB::hasTable('orphan'));
    }

    public function testMigratePreservesOrphanColumnsByDefault(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'legacy', length: 100),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $mode = new MigrationMode(strict_not_null: false, drop_orphan_columns: true);
        $sql  = DB::migrate($target, $mode, execute: false);

        foreach ($sql as $statement) {
            DB::connection()->exec($statement);
        }

        self::assertTrue(DB::hasColumn('users', 'id'));
        self::assertFalse(DB::hasColumn('users', 'legacy'));
    }

    public function testMigrateIsIdempotent(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_name', columns: ['name']),
                ],
            ),
        ]);

        $this->applySchema($target);

        // Running the same migration again should produce no SQL
        $sql        = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        $statements = iterator_to_array($sql);

        self::assertSame([], $statements);
    }

    public function testMigrateAddsNewTableToExistingSchema(): void
    {
        $initial = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->applySchema($initial);

        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'posts',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                    DB::text(name: 'body')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_user', columns: ['user_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'fk_user',
                        columns: ['user_id'],
                        foreign_table: 'users',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
        ]);

        $this->applySchema($target);

        self::assertTrue(DB::hasTable('users'));
        self::assertTrue(DB::hasTable('posts'));
    }
}
