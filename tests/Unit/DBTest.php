<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Fisharebest\Database\Connection;
use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\DatabaseException;
use Fisharebest\Database\Exceptions\InvalidSchema;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Query\AliasedExpression;
use Fisharebest\Database\Query\ColumnExpression;
use Fisharebest\Database\Query\FunctionExpression;
use Fisharebest\Database\Query\GroupConcatExpression;
use Fisharebest\Database\Query\Grammar\PostgreSqlGrammar;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\Value;
use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\AbstractTestCase;
use PDO;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DB::class)]
class DBTest extends AbstractTestCase
{
    public function testDropTableIfExistsQuotesLiteralTableName(): void
    {
        $connection = DB::connection();
        $connection->exec('CREATE TABLE "pfx_order as a.b""c" (id INTEGER)');
        $connection->exec('CREATE TABLE "order as a.b""c" (id INTEGER)');

        DB::dropTableIfExists(table: 'order as a.b"c');
        DB::dropTableIfExists(table: 'order as a.b"c');

        self::assertFalse(DB::hasTable(table: 'order as a.b"c'));
        self::assertSame(
            'order as a.b"c',
            $connection->queryOne("SELECT name FROM sqlite_master WHERE name = 'order as a.b\"c'"),
        );
    }

    public function testDropTableIfExistsDoesNotSuppressErrors(): void
    {
        $connection = DB::connection();
        $connection->exec('CREATE TABLE "pfx_parent" (id INTEGER PRIMARY KEY)');
        $connection->exec('CREATE TABLE "pfx_child" (parent_id INTEGER REFERENCES "pfx_parent"(id))');
        $connection->exec('INSERT INTO "pfx_parent" VALUES (1)');
        $connection->exec('INSERT INTO "pfx_child" VALUES (1)');

        $this->expectException(QueryException::class);
        DB::dropTableIfExists(table: 'parent');
    }

    public function testConnect(): void
    {
        self::assertInstanceOf(Connection::class, DB::connection());
    }

    public function testConnectReplacesExistingConnection(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        DB::attach(pdo: $pdo, prefix: 'alt_');

        self::assertSame('"alt_users"', DB::wrapTable('users'));
    }

    public function testAttachRequiresSQLiteForeignKeysEnabled(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('SQLite connections must enable foreign key enforcement before attaching');

        DB::attach(pdo: new Sqlite('sqlite::memory:'));
    }

    public function testAttachPreservesSQLiteCaseSensitiveLikeSetting(): void
    {
        $pdo = new Sqlite('sqlite::memory:');
        $pdo->exec('PRAGMA foreign_keys = ON');

        DB::attach(pdo: $pdo);

        self::assertSame('0', DB::connection()->queryOne("SELECT 'a' LIKE 'A'"));
    }

    public function testIntrospect(): void
    {
        $schema = DB::introspect();

        self::assertInstanceOf(Schema::class, $schema);
    }

    public function testFluentConstructors(): void
    {
        $object = DB::float(name: 'foo');
        self::assertSame('foo', $object->getName());

        $object = DB::foreignKey('foo', ['bar', 'baz'], 'qux', ['quux', 'quuz']);
        self::assertSame('foo', $object->getName());
        self::assertCount(2, $object->getColumns());
        self::assertSame('bar', $object->getColumns()[0]);
        self::assertSame('baz', $object->getColumns()[1]);
        self::assertSame('qux', $object->getForeignTable());
        self::assertCount(2, $object->getForeignColumns());
        self::assertSame('quux', $object->getForeignColumns()[0]);
        self::assertSame('quuz', $object->getForeignColumns()[1]);

        $object = DB::index(name: 'foo', columns: ['bar', 'baz']);
        self::assertSame('foo', $object->getName());
        self::assertCount(2, $object->getColumns());
        self::assertSame('bar', $object->getColumns()[0]);
        self::assertSame('baz', $object->getColumns()[1]);
        self::assertFalse($object->isUnique());
        self::assertTrue($object->isNotUnique());

        $object = DB::integer(name: 'foo');
        self::assertSame('foo', $object->getName());

        $object = DB::primaryKey(columns: ['foo', 'bar']);
        self::assertCount(2, $object->getColumns());
        self::assertSame('foo', $object->getColumns()[0]);
        self::assertSame('bar', $object->getColumns()[1]);

        $object = DB::schema();
        self::assertEmpty($object->getTables());

        $object = DB::table(name: 'foo');
        self::assertEmpty($object->getColumns());

        $object = DB::text(name: 'foo');
        self::assertSame('foo', $object->getName());

        $object = DB::datetime(name: 'foo');
        self::assertSame('foo', $object->getName());

        $object = DB::unique(name: 'foo', columns: ['bar', 'baz']);
        self::assertSame('foo', $object->getName());
        self::assertCount(2, $object->getColumns());
        self::assertSame('bar', $object->getColumns()[0]);
        self::assertSame('baz', $object->getColumns()[1]);
        self::assertTrue($object->isUnique());
        self::assertFalse($object->isNotUnique());

        $object = DB::varchar(name: 'foo', length: 32);
        self::assertSame('foo', $object->getName());
        self::assertSame(32, $object->getLength());
    }

    public function testQueryReturnsQueryBuilder(): void
    {
        $sql = DB::query('users')
            ->select('*')
            ->whereEqual('id', 1)
            ->toSql();

        self::assertSame('SELECT * FROM "pfx_users" WHERE "id" = ?', $sql);
    }

    public function testColumnAndValueHelpers(): void
    {
        self::assertInstanceOf(ColumnExpression::class, DB::column('u.name'));
        self::assertInstanceOf(RawExpression::class, DB::value('anonymous'));

        $query = DB::query()->from('users', 'u')
            ->select(DB::coalesce(DB::column('u.name'), DB::value('anonymous')));

        self::assertSame(
            'SELECT COALESCE("u"."name", ?) FROM "pfx_users" AS "u"',
            $query->toSql(),
        );
        self::assertSame(['anonymous'], $query->getBindings());
    }

    public function testNowCapturesPhpUtcTimeAsBoundExpression(): void
    {
        $before = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $now    = DB::now();
        $after  = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        self::assertSame('?', $now->compile(DB::connection()->grammar()));
        self::assertCount(1, $now->getBindings());
        $binding = $now->getBindings()[0];
        self::assertIsString($binding);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6}$/', $binding);
        $captured = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s.u',
            $binding,
            new DateTimeZone('UTC'),
        );
        self::assertInstanceOf(DateTimeImmutable::class, $captured);
        self::assertGreaterThanOrEqual($before, $captured);
        self::assertLessThanOrEqual($after, $captured);
        self::assertSame([$binding], $now->getBindings());
    }

    public function testAliasHelper(): void
    {
        $expression = DB::alias(DB::substring('u.name', 1, 5), 'short_name');

        self::assertInstanceOf(AliasedExpression::class, $expression);

        $query = DB::query()->from('users', 'u')
            ->select(DB::alias('u.id', 'user_id'), $expression)
            ->whereEqual('u.id', 7);

        self::assertSame(
            'SELECT "u"."id" AS "user_id", SUBSTRING("u"."name", ?, ?) AS "short_name" '
            . 'FROM "pfx_users" AS "u" WHERE "u"."id" = ?',
            $query->toSql(),
        );
        self::assertSame([1, 5, 7], $query->getBindings());
    }

    public function testExpressionBindingsFollowSqlOrder(): void
    {
        $query = DB::query()->from('users', 'u')
            ->select(DB::value('label'), DB::column('u.name'))
            ->whereEqual('u.name', DB::value('Alice'))
            ->groupBy(DB::coalesce(DB::column('u.name'), DB::value('other')))
            ->orderBy(DB::ascending(DB::coalesce(DB::column('u.name'), DB::value('last'))));

        self::assertSame(
            'SELECT ?, "u"."name" FROM "pfx_users" AS "u" WHERE "u"."name" = ? '
            . 'GROUP BY COALESCE("u"."name", ?) ORDER BY COALESCE("u"."name", ?) ASC',
            $query->toSql(),
        );
        self::assertSame(['label', 'Alice', 'other', 'last'], $query->getBindings());
    }

    public function testValueInLikeColumnPosition(): void
    {
        $query = DB::query('users')->select('name')
            ->whereLike(DB::value('Alice'), 'A%');

        self::assertSame(
            'SELECT "name" FROM "pfx_users" WHERE ? LIKE ? ESCAPE ?',
            $query->toSql(),
        );
        self::assertSame(['Alice', 'A%', '\\'], $query->getBindings());
    }

    public function testColumnAndValueInUpdate(): void
    {
        $query = DB::query()->from('users', 'u')->whereEqual('u.id', 7);
        $compiled = DB::connection()->grammar()->compileUpdate($query, [
            'name' => DB::column('u.email'),
            'email' => DB::value('updated@example.com'),
        ]);

        self::assertSame(
            'UPDATE "pfx_users" AS "u" SET "name" = "u"."email", "email" = ? WHERE "u"."id" = ?',
            $compiled->sql,
        );
        self::assertSame(['updated@example.com', 7], $compiled->bindings);
    }

    public function testGroupConcatUsesQueryGrammar(): void
    {
        $expression = DB::groupConcat('name', ' | ');

        self::assertInstanceOf(GroupConcatExpression::class, $expression);
        self::assertSame(
            'SELECT GROUP_CONCAT("name", \' | \') FROM "pfx_users"',
            DB::query('users')->select($expression)->toSql(),
        );
    }

    public function testQueryWithoutTable(): void
    {
        $sql = DB::query()
            ->select('*')
            ->from('users')
            ->whereEqual('id', 1)
            ->toSql();

        self::assertSame('SELECT * FROM "pfx_users" WHERE "id" = ?', $sql);
    }

    public function testTransaction(): void
    {
        $result = DB::transaction(static fn (): string => 'ok');

        self::assertSame('ok', $result);
    }

    public function testTransactionDDLCallsCallback(): void
    {
        $called = false;

        DB::transactionDDL(static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
    }


    public function testMigrateRejectsIntegerPrimaryKeyWithoutAutoIncrement(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "users": single-column integer primary key "id" must be auto-increment',
        );

        $void = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
    }

    public function testMigrateAcceptsIntegerPrimaryKeyWithAutoIncrement(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        $sql        = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        $statements = iterator_to_array($sql);

        self::assertNotEmpty($statements);
    }

    public function testMigrateAcceptsCompositePrimaryKeyWithoutAutoIncrement(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'user_roles',
                columns: [
                    DB::integer(name: 'user_id')->notNull(),
                    DB::integer(name: 'role_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['user_id', 'role_id']),
            ),
        ]);

        $sql        = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        $statements = iterator_to_array($sql);

        self::assertNotEmpty($statements);
    }

    public function testMigrateRejectsForeignKeyWithoutBackingIndex(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'orders',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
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

        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessageExact(
            'Table "orders": foreign key "fk_user" on column(s) "user_id" must have a backing index',
        );

        $void = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
    }

    public function testMigrateAcceptsForeignKeyWithBackingIndex(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'orders',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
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

        $sql        = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        $statements = iterator_to_array($sql);

        self::assertNotEmpty($statements);
    }

    public function testMigrateExecutesSQLiteRebuildWithoutCascadingDeletes(): void
    {
        $source = DB::schema(tables: [
            DB::table(
                name: 'migration_parents',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 10),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'migration_children',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'parent_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'migration_child_parent_ix', columns: ['parent_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'migration_child_parent_fk',
                        columns: ['parent_id'],
                        foreign_table: 'migration_parents',
                        foreign_columns: ['id'],
                    )->onDeleteCascade(),
                ],
            ),
        ]);
        $this->applySchema($source);

        DB::query('migration_parents')->insert(['id' => 1, 'name' => 'parent']);
        DB::query('migration_children')->insert(['id' => 1, 'parent_id' => 1]);

        $target = $source->withTable(
            'migration_parents',
            static fn ($table) => $table->alterColumn(DB::varchar(name: 'name', length: 20)),
        );
        $mode = new MigrationMode(strict_not_null: false);

        $preview = DB::migrate(target: $target, mode: $mode, execute: false);

        self::assertNotEmpty(iterator_to_array($preview));
        self::assertSame(1, DB::query('migration_children')->count());

        $sql = DB::migrate(target: $target, mode: $mode, execute: true);

        self::assertNotEmpty(iterator_to_array($sql));
        self::assertSame(1, DB::query('migration_parents')->count());
        self::assertSame(1, DB::query('migration_children')->count());
        self::assertSame([], DB::connection()->queryAll('PRAGMA foreign_key_check'));
        self::assertSame(1, (int) DB::connection()->queryOne('PRAGMA foreign_keys'));
        self::assertFalse(DB::connection()->pdo()->inTransaction());
    }

    public function testMigrateAddsPrimaryKeyToPopulatedSQLiteTable(): void
    {
        DB::connection()->exec(
            'CREATE TABLE "pfx_legacy_items" ("id" INTEGER NOT NULL, "name" VARCHAR(50) NOT NULL)',
        );
        DB::connection()->exec("INSERT INTO \"pfx_legacy_items\" VALUES (1, 'one'), (2, 'two')");

        $target = DB::schema(tables: [
            DB::table(
                name: 'legacy_items',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 50)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        DB::migrate(target: $target, mode: new MigrationMode(strict_not_null: false), execute: true);

        self::assertSame(2, DB::query('legacy_items')->count());
        self::assertSame(
            ['1', '2'],
            DB::connection()->queryColumn('SELECT "id" FROM "pfx_legacy_items" ORDER BY "id"'),
        );
        self::assertSame(
            ['one', 'two'],
            DB::connection()->queryColumn('SELECT "name" FROM "pfx_legacy_items" ORDER BY "id"'),
        );
        self::assertSame(
            ['id'],
            DB::introspect()->getTable('legacy_items')->getPrimaryKey()?->getColumns(),
        );
    }

    public function testMigrateAddsNewPrimaryKeyInTwoPhases(): void
    {
        DB::connection()->exec('CREATE TABLE "pfx_legacy_items" ("name" VARCHAR(50) NOT NULL)');
        DB::connection()->exec("INSERT INTO \"pfx_legacy_items\" VALUES ('one'), ('two')");

        $target = DB::schema(tables: [
            DB::table(
                name: 'legacy_items',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 50)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
        ]);

        DB::migrate(target: $target, mode: new MigrationMode(strict_not_null: false), execute: true);

        self::assertSame(
            '2',
            DB::connection()->queryOne('SELECT COUNT(*) FROM "pfx_legacy_items" WHERE "id" IS NULL'),
        );

        DB::connection()->exec('UPDATE "pfx_legacy_items" SET "id" = rowid');
        DB::migrate(target: $target, mode: new MigrationMode(strict_not_null: true), execute: true);

        self::assertSame(
            ['1', '2'],
            DB::connection()->queryColumn('SELECT "id" FROM "pfx_legacy_items" ORDER BY "id"'),
        );
        self::assertSame(
            ['id'],
            DB::introspect()->getTable('legacy_items')->getPrimaryKey()?->getColumns(),
        );
    }

    public function testHasTable(): void
    {
        DB::connection()->exec('CREATE TABLE pfx_users (id INTEGER PRIMARY KEY, name TEXT)');

        self::assertTrue(DB::hasTable('users'));
        self::assertFalse(DB::hasTable('nonexistent'));
    }

    public function testHasColumn(): void
    {
        DB::connection()->exec('CREATE TABLE pfx_users (id INTEGER PRIMARY KEY, name TEXT)');

        self::assertTrue(DB::hasColumn('users', 'name'));
        self::assertFalse(DB::hasColumn('users', 'nonexistent'));
    }

    public function testIdentityInsertCallsItsCallback(): void
    {
        $called = false;
        DB::identityInsert('users', static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
    }

    public function testRaw(): void
    {
        $expr = DB::raw('NOW()');

        self::assertInstanceOf(RawExpression::class, $expr);
        self::assertSame('NOW()', $expr->toSql());
        self::assertSame([], $expr->getBindings());
    }

    public function testRawWithBindings(): void
    {
        $expr = DB::raw('COALESCE(?, ?)', ['a', 'b']);

        self::assertSame('COALESCE(?, ?)', $expr->toSql());
        self::assertSame(['a', 'b'], $expr->getBindings());
    }

    public function testMin(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::min('salary');

        self::assertInstanceOf(FunctionExpression::class, $expr);
        self::assertSame('MIN("salary")', $expr->compile($grammar));
    }

    public function testMax(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::max('salary');

        self::assertSame('MAX("salary")', $expr->compile($grammar));
    }

    public function testAvg(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::avg('salary');

        self::assertSame('AVG("salary")', $expr->compile($grammar));
    }

    public function testSum(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::sum('total');

        self::assertSame('SUM("total")', $expr->compile($grammar));
    }

    public function testCount(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('COUNT(*)', DB::count()->compile($grammar));
        self::assertSame('COUNT("id")', DB::count('id')->compile($grammar));
    }

    public function testCountDistinct(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('COUNT(DISTINCT "email")', DB::countDistinct('email')->compile($grammar));
    }

    public function testCoalesce(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::coalesce(DB::column('first_name'), DB::value('Anonymous'));

        self::assertSame('COALESCE("first_name", ?)', $expr->compile($grammar));
        self::assertSame(['Anonymous'], $expr->getBindings());
    }

    public function testConcat(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::concat(DB::column('first_name'), DB::value(' '), DB::column('last_name'));

        self::assertSame('CONCAT("first_name", ?, "last_name")', $expr->compile($grammar));
        self::assertSame([' '], $expr->getBindings());
    }

    public function testGreatest(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::greatest(DB::column('a'), DB::value(1), DB::column('c'));

        self::assertSame('GREATEST("a", ?, "c")', $expr->compile($grammar));
        self::assertSame([1], $expr->getBindings());
    }

    public function testLeast(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::least(DB::column('a'), DB::value(2), DB::column('c'));

        self::assertSame('LEAST("a", ?, "c")', $expr->compile($grammar));
        self::assertSame([2], $expr->getBindings());
    }

    public function testListagg(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::listagg('name');

        self::assertSame('LISTAGG("name")', $expr->compile($grammar));
    }

    public function testNullIf(): void
    {
        $grammar = new PostgreSqlGrammar();
        $expr    = DB::nullIf('status', 'deleted');

        self::assertSame('NULLIF("status", ?)', $expr->compile($grammar));
        self::assertSame(['deleted'], $expr->getBindings());
    }

    public function testAbs(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('ABS("balance")', DB::abs('balance')->compile($grammar));
    }

    public function testArithmeticExpressions(): void
    {
        $grammar = new PostgreSqlGrammar('pfx_');
        $left    = DB::column('items.amount');
        $right   = DB::value(3);

        self::assertSame('("pfx_items"."amount" + CAST(? AS BIGINT))', DB::add($left, $right)->compile($grammar));
        self::assertSame('("pfx_items"."amount" - CAST(? AS BIGINT))', DB::subtract($left, $right)->compile($grammar));
        self::assertSame('("pfx_items"."amount" * CAST(? AS BIGINT))', DB::multiply($left, $right)->compile($grammar));
        self::assertSame('("pfx_items"."amount" / CAST(? AS BIGINT))', DB::divide($left, $right)->compile($grammar));

        $expression = DB::multiply(
            DB::subtract($left, DB::value(1)),
            DB::add(DB::value(2), DB::value(3)),
        );

        self::assertSame(
            '(("items"."amount" - CAST(? AS BIGINT)) * (CAST(? AS BIGINT) + CAST(? AS BIGINT)))',
            $expression->compile($grammar, ['items']),
        );
        self::assertSame([1, 2, 3], $expression->getBindings());
        self::assertSame([3], DB::divide($left, $right)->getBindings());
    }

    public function testRound(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('ROUND("price", ?)', DB::round('price', 2)->compile($grammar));
        self::assertSame([2], DB::round('price', 2)->getBindings());
    }

    public function testLength(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('CHAR_LENGTH("name")', DB::length('name')->compile($grammar));
    }

    public function testLower(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('LOWER("email")', DB::lower('email')->compile($grammar));
    }

    public function testUpper(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('UPPER("name")', DB::upper('name')->compile($grammar));
    }

    public function testTrim(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame('TRIM("value")', DB::trim('value')->compile($grammar));
    }

    public function testReplace(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame(
            'REPLACE("name", ?, ?)',
            DB::replace('name', 'foo', 'bar')->compile($grammar),
        );
        self::assertSame(['foo', 'bar'], DB::replace('name', 'foo', 'bar')->getBindings());
    }

    public function testSubstring(): void
    {
        $grammar = new PostgreSqlGrammar();

        self::assertSame(
            'SUBSTRING("name", CAST(? AS INTEGER), CAST(? AS INTEGER))',
            DB::substring('name', 1, 5)->compile($grammar),
        );
        self::assertSame([1, 5], DB::substring('name', 1, 5)->getBindings());
    }

    public function testWrapColumn(): void
    {
        self::assertSame('*', DB::wrapColumn('*'));
        self::assertSame('"bonus"', DB::wrapColumn('bonus'));
        self::assertSame('"pfx_employees"."bonus"', DB::wrapColumn('employees.bonus'));
        self::assertSame('"pfx_employees".*', DB::wrapColumn('employees.*'));
        self::assertSame('"bonus" AS "b"', DB::wrapColumn('bonus AS b'));
        self::assertSame('"pfx_employees"."bonus" AS "b"', DB::wrapColumn('employees.bonus AS b'));
    }

    public function testWrapColumnWithPrefix(): void
    {
        self::assertSame('"bonus"', DB::wrapColumn('bonus'));
        self::assertSame('"pfx_employees"."bonus"', DB::wrapColumn('employees.bonus'));
        self::assertSame('"pfx_employees".*', DB::wrapColumn('employees.*'));
        self::assertSame('"pfx_employees"."bonus" AS "b"', DB::wrapColumn('employees.bonus AS b'));
    }

    public function testWrapTable(): void
    {
        self::assertSame('"pfx_employees"', DB::wrapTable('employees'));
        self::assertSame('"pfx_employees" AS "e"', DB::wrapTable('employees AS e'));
    }

    public function testMigrateAcceptsForeignKeyWithCompositeBackingIndex(): void
    {
        $target = DB::schema(tables: [
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'orders',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                    DB::datetime(name: 'created_at')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'ix_user_created', columns: ['user_id', 'created_at']),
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

        $sql        = DB::migrate($target, new MigrationMode(strict_not_null: false), execute: false);
        $statements = iterator_to_array($sql);

        self::assertNotEmpty($statements);
    }
}
