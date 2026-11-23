![PSR-12](badges/phpcs.svg)
![PHPStan](badges/phpstan.svg)
![Psalm](badges/psalm.svg)
![PHPUnit](badges/phpunit.svg)
![Test coverage](badges/coverage.svg)
![Infection](badges/infection.svg)

# Database abstraction layer for schema management and query building

Writing database abstraction layers is hard. Why not use one of the existing libraries?

* [`illuminate/database`](https://github.com/illuminate/database) provides only updates to a known/existing schema. I need something that will update an existing schema to match a definition.
* [`doctrine/dbal`](https://doctrine/dbal) provides support for every feature of every database, not for abstracting away the differences between them.
* I need something that will update the data to fit the new structure were possible, such as deleting rows that would violate a foreign key.

## Philosophy

* Code is designed to be clear and straightforward.
* Only support features that are common to all databases.
* No external dependencies.
* Follow [semantic versioning](https://semver.org).
* Use ANSI standard SQL where possible.  Use vendor-specific SQL only when necessary.
* Modern tooling:
  * [phpcs](https://github.com/PHPCSStandards/PHP_CodeSniffer) for [PSR-12](https://www.php-fig.org/psr/psr-12)
  * [phpstan](https://phpstan.org) at max level
  * [phpunit](https://phpunit.de/) at 100% coverage
  * [infection](https://infection.github.io) at 95%+ MSI

## Supported databases and versions

* [MySQL](https://www.mysql.com) - 8.0, 8.4, 9.7
* [MariaDB](https://mariadb.org) - 10.6, 10.11, 11.4, 11.8, 12.2
* [PostgreSQL](https://www.postgresql.org) - 14, 15, 16, 17, 18
* [SQLite](https://www.sqlite.org)
* [SQL-Server](https://www.microsoft.com/en-us/sql-server) - 2019, 2022, 2025
* [Firebird](https://firebirdsql.org) - 5

Other versions may be considered if docker images are available.

## Identifiers

* Maximum length of 31 characters, minus the length of the optional table prefix. This restriction comes from Firebird.
* Only ASCII characters are allowed.  This restriction comes from Firebird.
* Identifiers that differ only by case are not allowed.  Tables `Users` and `users` may not co-exist. This restriction comes from SQLite.
* Although we always quote identifers because they may contain reserved words, there is no reason for a table called `foo'"\   bar`. So we only allow `[-_+$# A-Za-z0-9]`.

Note that these restrictions only apply to schema definitions created by this library.  When introspecting existing databases, we will accept any identifiers that the database allows.  If you already have a table called, `foo'"\   bar`, then you will be able to introspect it.

## Supported column types

* String (`VARCHAR`) up to 2000 characters, with a case/accent-insensitive, four-byte, UTF8 collation.
* Text (`TEXT`), with a case/accent-insensitive, four-byte, UTF8 collation.
* Four-byte signed integer (`INTEGER`)
* Floating point (`DOUBLE PRECISION`)
* Timestamp (`TIMESTAMP` / `DATETIME`); maximum available precision, no time-zone, no default value.

## Supported foreign key actions

* Default is `NO ACTION` for SQL-Server and `RESTRICT` for other databases
* `CASCADE`
* `SET NULL`

## Other restrictions

`CASCADE` and `SET NULL` are not available for self-relations, as SQL-Server does not support them.

Since Firebird converts all table/column names to upper-case internally, we
cannot allow two tables/columns that differ only by case.
If you have tables called `users` and `Users`, you will need to rename one of them.

## How to use

All API methods are accessed via static methods on class `DB`.

SQLite connections must have foreign key enforcement enabled before they are
attached. Set `PRAGMA foreign_keys = ON` on the PDO connection before calling
`DB::attach()`; attaching a SQLite connection with foreign keys disabled throws
a `DatabaseException`.

```php
use Fisharebest\Database\DB;

// Create a PDO object however you wish
// SQLite connections need to enable foreign keys.
$pdo->exec('PRAGMA foreign_keys = ON');

// Attach it to the library.
DB::attach(pdo: $pdo, prefix: $table_prefix = '');                // default connection
DB::attach(pdo: $pdo, prefix: $table_prefix = '', name: 'other'); // named connection

// API methods that need a connection can use the default one, or a named one.
DB::query();                      // uses the default connection
DB::connection('other')->query(); // uses a named connection

// This only disconnects this library from the PDO object. It won't get closed
// until you unset your $pdo object, or garbage collection removes it.
DB::disconnect();
DB::disconnect('other');
```

Each `Connection`, except Firebird connections, keeps up to 100 idle prepared statements in memory. An active
cursor retains its statement; a second query using the same SQL prepares another
statement until the cursor is finished or discarded. The cache belongs to one PDO
connection and must not be shared between connections. Callers must provide
exactly one binding per SQL placeholder. For a different capacity or a test double, assign a `StatementCacheInterface`
to the connection. Set it to `null` to disable caching temporarily, and restore
the same instance to retain its idle statements:

```php
use Fisharebest\Database\ArrayStatementCache;
use Fisharebest\Database\Connection;

$connection = new Connection($pdo);
$connection->setStatementCache(new ArrayStatementCache(50));
$cache = $connection->statementCache();
$connection->setStatementCache(null);
// Run one-off SQL here.
$connection->setStatementCache($cache);
```

To observe executed SQL, assign a `StatementLoggerInterface` with
`$connection->setStatementLogger($logger)`. Its `log(string $sql, array $bindings,
float $duration, QueryException|null $error)` method receives successful and
failed prepared queries as well as `exec()` calls (with empty bindings). Duration
is elapsed seconds, including preparation and binding for prepared queries, but
excluding result fetching and logging; it can be used to log only queries above
a chosen threshold. The callback runs after execution, before results are fetched;
it does not report fetch or cursor-close errors. SQL and bindings are passed
separately, so a logger must redact sensitive bindings before writing them to a
log. Logging is off by default; pass `null` to disable it and use
`statementLogger()` to retrieve the current logger.

## Prepared-statement caching benchmark

Run `BENCH_DB_PASSWORD=test php bin/benchmark-prepared-statements.php` against a local
MySQL-compatible database named `test` with user `test`. Override the connection
using `BENCH_DSN` and `BENCH_DB_USER`; pass optional iteration and round counts as
arguments, for example `BENCH_DB_PASSWORD=test php bin/benchmark-prepared-statements.php 2000 5`.

The script creates two randomly named benchmark tables, populates 1,000 parent
rows and five detail rows per parent, and drops both tables when finished. It
times point lookups, five-row joins, and indexed updates via `Connection`, with
native PDO prepares and alternating cached/uncached runs. It reports per-round
prepare/cache-hit counts and median timings. Results depend on the server,
connection latency, SQL workload, and result size.

## Schema builder

Create an in-memory schema definition using static factory methods and fluent modifiers.

### Column types

```php
DB::integer('id')->autoIncrement()->notNull()
DB::integer('age')->default(0)->notNull()
DB::integer('score')->null()

DB::float('price')->default(0.0)->notNull()
DB::float('rating')->null()

DB::varchar('name', 100)->default('')->notNull()
DB::varchar('status', 20)->null()

DB::text('body')->notNull()
DB::text('notes')->null()

DB::datetime('created_at')->notNull()
DB::datetime('deleted_at')->null()
```

### Keys and indexes

```php
DB::primaryKey(['id'])

DB::unique('ux_users_email', ['email'])

DB::index('ix_users_status', ['status'])
DB::index('ix_users_name_email', ['name', 'email'])  // Composite
```

### Foreign keys

```php
DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])
DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])->onDeleteCascade()
DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])->onDeleteSetNull()
DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])->onUpdateCascade()
DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])->onUpdateSetNull()
```

### Tables and schemas

```php
$users = DB::table(
    name: 'users',
    columns: [
        DB::integer('id')->autoIncrement()->notNull(),
        DB::varchar('name', 100)->notNull(),
        DB::varchar('email', 200)->notNull(),
        DB::integer('age')->null(),
        DB::datetime('created_at')->notNull(),
    ],
    primary_key: DB::primaryKey(['id']),
    indexes: [
        DB::unique('ux_users_email', ['email']),
        DB::index('ix_users_name', ['name']),
    ],
    foreign_keys: [],
);

$orders = DB::table(
    name: 'orders',
    columns: [
        DB::integer('id')->autoIncrement()->notNull(),
        DB::integer('user_id')->notNull(),
        DB::float('amount')->notNull(),
    ],
    primary_key: DB::primaryKey(['id']),
    indexes: [
        DB::index('ix_orders_user', ['user_id']),
    ],
    foreign_keys: [
        DB::foreignKey('fk_orders_user', ['user_id'], 'users', ['id'])->onDeleteCascade(),
    ],
);

$schema = DB::schema([$users, $orders]);
```

Schema tables, table columns, indexes and foreign keys, and key/index column
arrays must be zero-based lists. Key and index column lists must also be
non-empty. Invalid inputs throw `InvalidArgumentException`.

Schemas are immutable. Use `addTable()` for a new table, `replaceTable()` to
replace an existing table by name, or `alterTable()` to derive a replacement
from an existing table:

```php
use Fisharebest\Database\Schema\Table;

$schema = $schema->replaceTable($users);
$schema = $schema->alterTable(
    'users',
    fn (Table $table) => $table->addColumn(DB::text('notes')),
);
```

Both `replaceTable()` and `alterTable()` require the table to exist. The table
returned by an `alterTable()` callback is replaced by its own name, so the
callback should return a table with the requested name. These operations
change the schema definition, not the database; use a migration to apply it.

### Schema prefixing

Add a prefix to all tables/indexes in your schema definition so that
you can compare it to an introspected schema that also has a prefix.

```php
$schema = $schema->withPrefix('pfx_');
```

### Schema introspection

```php
$schema = DB::introspect();       // Introspect existing database schema
DB::hasTable('users');            // Check if a table exists
DB::hasColumn('users', 'email');  // Check if a column exists
```

`DB::dropTableIfExists('users')` drops the prefixed table if it exists. It uses
`DROP TABLE IF EXISTS` where supported; Firebird checks for the table first, so
concurrent schema changes can occur between the check and the drop. Other
database errors, including errors caused by dependencies, are not suppressed.

### Migrations

One purpose of this library is to generate a migration SQL script that will update
an existing database schema to match a new schema definition.

Specifically, it is designed for remote databases, where the migration needs to
proceed without error, even if there is data that conflicts with the new schema.

For example, if you add a foreign-key constraint and there are already rows in the database that violate the constraint, the conflicting values will be deleted or
set to null, depending on the specified foreign-key action.

Similarly, if you add a unique index and there are already duplicate values in the database, the index will be changed to a non-unique index.

```php
use Fisharebest\Database\Schema\MigrationMode;

// Generate migration SQL.  The migration mode must be chosen explicitly.
// Lax (strict_not_null: false) is data-aware and safe for populated databases.
$sql = DB::migrate($schema, new MigrationMode(strict_not_null: false), execute: false);

// Strict enforces NOT NULL constraints, failing if existing data conflicts.
// Control orphan handling (tables/columns in DB but not in schema).
$sql = DB::migrate($schema, new MigrationMode(
    strict_not_null: true,
    drop_orphan_columns: true,
    drop_orphan_tables: true,
), execute: false);

// Execute the migration transactionally and still return the generated SQL.
$sql = DB::migrate($schema, new MigrationMode(strict_not_null: false), execute: true);
```

By default, `DB::migrate()` only generates SQL for preview. With `execute: true`,
it runs the statements through `transactionDDL()`. For SQLite, it temporarily
disables foreign-key enforcement outside the transaction to prevent table
rebuilds from triggering `ON DELETE` actions, checks all foreign keys before
committing and then restores enforcement. SQLite migrations cannot be executed
inside an existing transaction.

## Query builder

The query builder provides a fluent, driver-agnostic interface for building and executing SQL queries.
Each database engine has its own grammar class that compiles queries to the correct SQL dialect.

NOTE that we only support features that are available in all databases.
If your favourite SQL construct is not listed here, then it is likely that one or more
databases do not support it.

Note that Firebird returns float columns as strings.
Note that PostgreSQL returns float columns as strings on PHP <8.4.

### Getting started

```php
// Create a query-builder object
$query = DB::query();

// Select, insert, update or delete from a table
$query = DB::query('table');

// Alternative syntax allows you to write a query with no tables or use a
// more natural syntax DB::query()->select(...)->from(...)->where(...)
$query = DB::query()->from('table');

// Fetching results
$query->get(); // all rows as objects
$query->cursor(); // lazy generator for all rows
$query->first(); // The first row as an object - or null
$query->pluck('value_column'); // A list of values from a single column
$query->pluck('value_column', 'key_column'); // An associative array of values
$query->count(); // The number of rows in the query

// Queries are immutable and can be re-used.
$rows  = $query->get();
$count = $query->count();

// $query->get() returns an array of stdClass objects by default.
// Using the 'as' parameter, you can return rows as your own type.
$query->get(as: DataTransferObject::class);
// Using the 'in' parameter, you can wrap the array in a collection or similar.
$query->get(in: Collection::class);
$query->pluck('value_column', in: Collection::class);
$query->pluck('value_column', 'key_column', in: Collection::class);

// If no ->select() clause is specified, ->select('*') is assumed.
DB::query('users')->select('name', 'email')->get();   // Specific columns

// Add where clauses, joins, group-by, etc. using fluent modifiers.
$query = DB::query('users')->whereNull('banned');

DB::query('users')->distinct()->get();                // Distinct rows
DB::query('users')->first();                          // First row or null
DB::query('users')->value('name');                    // Single column value
DB::query('users')->value(DB::coalesce(DB::column('nickname'), DB::value('Anonymous'))); // Expression value
DB::query('users')->pluck('name');                    // Column as list
DB::query('users')->pluck('name', 'id');              // Column keyed by another
DB::query('users')->cursor();                         // Lazy generator
DB::query('users')->exists();                         // true if rows exist
DB::query('users')->doesntExist();                    // true if no rows exist
```

### WHERE clauses

```php
// Comparison (AND)
->whereEqual('status', 'active')
->whereNotEqual('role', 'guest')
->whereGreaterThan('age', 18)
->whereGreaterThanOrEqual('score', 50)
->whereLessThan('price', 100)
->whereLessThanOrEqual('quantity', 10)
->whereLike('name', 'A%')
->whereNotLike('email', '%example%')
->whereILike('name', 'a%')            // Case-insensitive LIKE
->whereRegex('name', '^A')           // PostgreSQL/MySQL/MariaDB only
->whereIRegex('name', '^a')          // Case-insensitive regex

// Comparison (OR)
->orWhereEqual('role', 'admin')
->orWhereNotEqual('status', 'banned')
->orWhereGreaterThan('age', 65)
->orWhereGreaterThanOrEqual('score', 90)
->orWhereLessThan('price', 5)
->orWhereLessThanOrEqual('quantity', 0)
->orWhereLike('name', 'B%')
->orWhereNotLike('email', '%test%')
->orWhereILike('name', 'b%')
->orWhereRegex('name', '^B')
->orWhereIRegex('name', '^b')

// IN / NOT IN
->whereIn('status', ['active', 'pending'])
->whereNotIn('id', [1, 2, 3])
->whereIn(DB::coalesce(DB::column('nickname'), DB::value('Anonymous')), ['Anonymous'])
->whereInSubquery('id', $subquery)   // Single-column subquery
->whereNotInSubquery('id', $subquery)
->whereInSubquery(DB::coalesce(DB::column('manager_id'), DB::value(0)), $subquery)

// NULL checks
->whereNull('deleted_at')
->whereNotNull('email')
->whereNull(DB::nullIf('nickname', 'Anonymous'))

// BETWEEN
->whereBetween('age', 18, 65)
->whereNotBetween('price', 100, 200)
->whereBetween(DB::abs('balance'), 10, 100)

// EXISTS / NOT EXISTS
->whereExists($subquery)
->whereNotExists($subquery)

// Raw SQL
->whereRaw('"age" > ?', [18])

// Nested groups
->whereNested(fn($q) => $q->whereEqual('a', 1)->orWhereEqual('b', 2))
->orWhereNested(fn($q) => $q->whereEqual('c', 3)->whereEqual('d', 4))
```

### Joins

```php
->join('orders', ['orders.user_id' => 'users.id'])
->leftJoin('orders', ['orders.user_id' => 'users.id'])
->crossJoin('categories')

// Join with a literal value
use Fisharebest\Database\Query\Value;
->leftJoin('orders', ['orders.user_id' => 'users.id', 'orders.status' => new Value('active')])
```

### GROUP BY / HAVING

```php
->groupBy('status')
->groupBy('country', 'city')           // Multiple columns

->havingEqual('total', 100)
->havingNotEqual('count', 0)
->havingGreaterThan('total', 50)
->havingGreaterThanOrEqual('avg', 3.5)
->havingLessThan('count', 10)
->havingLessThanOrEqual('max', 999)
->havingGreaterThan(DB::count(), DB::value(5)) // Expressions on either side
->havingLike('label', 'A%')
->havingNotLike('label', '%test%')
->havingRaw('COUNT(*) > ?', [5])

// OR variants (all of the above have an orHaving* form)
->orHavingEqual('total', 100)
->orHavingGreaterThan('total', 50)
->orHavingLike('label', 'A%')
->orHavingRaw('COUNT(*) > ?', [5])

// Nested groups (to control AND/OR precedence)
->havingNested(fn($q) => $q->havingGreaterThan('total', 1000)->orHavingLessThan('total', 10))
->orHavingNested(fn($q) => $q->havingEqual('a', 1)->havingEqual('b', 2))
```

### ORDER BY / LIMIT / OFFSET

```php
->orderBy(
    DB::ascending('name'),
    DB::descending('created_at'),
    DB::order(DB::ordinal(2), \SortDirection::Descending),
)

->limit(10)
->offset(20)
->take(10)              // Alias for limit()
->skip(20)              // Alias for offset()
->limitOne()            // Shorthand for limit(1)
```

`SortDirection` is the global PHP 8.6 enum. Composer autoloads a compatible polyfill on earlier PHP versions.
Pass all orderings in one call; calling `orderBy()` again is an error. For a raw
ordering expression, use `DB::ascending(DB::raw(...))` or `DB::descending(DB::raw(...))`.

Ordinals are one-based; the database checks whether a position exists. Avoid using
them with `SELECT *`: the column order depends on the table schema, so schema
changes can silently change the sort order. Reordering an explicit select list
has the same effect.

An offset greater than zero requires an `orderBy()` clause. Without an offset, a limit can be used
without ordering, but the selected rows are not predictable. SQL Server uses `TOP` for these queries;
an unordered limited `UNION` is not supported on SQL Server.

### Aggregates

```php
DB::query('users')->count();                  // COUNT(*)
DB::query('users')->count('email');           // COUNT(email)
DB::query('users')->countDistinct('status');  // COUNT(DISTINCT status)
```

### INSERT / UPDATE / DELETE

```php
// Insert
DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com']);

// Insert a SQL expression with a bound parameter
DB::query('users')->insert(['name' => DB::raw('UPPER(?)', ['Alice'])]);

// Capture the PHP clock in UTC (microseconds, or Firebird's four fractional digits)
DB::query('users')->insert(['name' => 'Alice', 'created_at' => DB::now()]);

// Batch insert
DB::query('users')->insertBatch([['name' => 'Alice'], ['name' => 'Bob']]);

// Batch rows may also contain expressions
DB::query('users')->insertBatch([
    ['name' => DB::raw('UPPER(?)', ['Alice'])],
    ['name' => 'Bob'],
]);

// Insert rows returned by a SELECT; columns must match the SELECT order
DB::query('archived_users')->insertFrom(
    ['name', 'email'],
    DB::query('users')->select('name', 'email')->whereEqual('active', 0),
);

// Insert and get the auto-increment ID
$id = DB::query('users')->insertGetId(['name' => 'Alice'], 'id');

// Update (returns affected row count)
DB::query('users')->whereEqual('id', 1)->update(['name' => 'Updated']);
DB::query('users')->whereEqual('id', 1)->update(['updated_at' => DB::now()]);

// Update with a SQL expression and a bound parameter
DB::query('users')->whereEqual('id', 1)->update([
    'age' => DB::raw(DB::wrapColumn('age') . ' + ?', [1]),
]);

// Delete (returns affected row count)
DB::query('users')->whereEqual('id', 1)->delete();

// Delete at most 100 matching rows
DB::query('users')->whereEqual('active', 0)->limit(100)->delete();

// Insert a new row or update an existing row
DB::query('settings')->insertOrUpdate(
    ['key' => 'theme'],    // Matching key values
    ['value' => 'dark'],   // Values to insert, also used to update by default
);

// Expressions in insert values also work in the default update branch
DB::query('settings')->insertOrUpdate(
    ['key' => 'last_modified'],
    ['value' => DB::now()],
);
```

To update with different values or expressions, pass a third argument:

```php
DB::query('counters')->insertOrUpdate(
    ['name' => 'visits'],
    ['count' => 1],
    ['count' => DB::raw(DB::wrapColumn('count') . ' + ?', [1])],
);
```

Key columns must not also appear in the insert or update values. This replaces
`upsert()` and `compileUpsert()`; custom grammars implement
`compileInsertOrUpdate($query, $key_values, $insert_values, $update_values)`.

The rows selected by a limited delete are unpredictable; `orderBy()` is not applied to `DELETE`.
SQLite's limited delete uses `rowid`, so it requires a rowid table (not `WITHOUT ROWID`).

### Expression helpers

Use `DB::raw()` for raw SQL fragments in select, orderBy, etc.

```php
// Raw expressions
DB::query('users')->select('name', DB::raw('COUNT(*) AS total'))->groupBy('name')->get();

// Override the usual interpretation of a string as a column or a bound value
DB::query('users')->whereEqual('users.email', DB::column('users.backup_email'));
DB::query('users')->select(DB::coalesce(DB::column('nickname'), DB::value('Anonymous')))->get();

// Give a selected expression (or column) a quoted alias
DB::query('users')->select(DB::alias(DB::substring('name', 1, 5), 'short_name'))->get();
DB::query('users')->select(DB::alias('name', 'display_name'))->get();
```

### SQL function expressions

Static methods on `DB` create cross-database function expressions for use in `select()`, `orderBy()`, `groupBy()`, `whereEqual()`, etc.

```php
// Aggregate functions
DB::avg('price')                  // AVG("price")
DB::count()                       // COUNT(*)
DB::count('email')                // COUNT("email")
DB::countDistinct('status')       // COUNT(DISTINCT "status")
DB::max('price')                  // MAX("price")
DB::min('price')                  // MIN("price")
DB::sum('amount')                 // SUM("amount")
DB::groupConcat('name', ' | ')     // Engine-specific aggregate with a custom separator
DB::listagg('name')               // LISTAGG("name")

// Comparison functions
DB::coalesce(DB::column('nickname'), DB::value('Anonymous')) // COALESCE("nickname", ?)
DB::greatest(DB::column('a'), DB::column('b'))                // GREATEST("a", "b")
DB::least(DB::column('a'), DB::column('b'))                   // LEAST("a", "b")
DB::nullIf('status', 'unknown')   // NULLIF("status", ?)

// Numeric functions
DB::add(DB::column('price'), DB::value(2))       // Addition
DB::subtract(DB::length('name'), DB::value(1))   // Subtraction
DB::multiply(DB::column('price'), DB::value(2))  // Multiplication
DB::divide(DB::column('price'), DB::value(2))    // Division
DB::modulus(DB::column('year'), DB::value(100))  // Remainder
DB::abs('balance')                               // Absolute
DB::round('price', 2)                            // Round to precision

// String functions
DB::concat(DB::column('first'), DB::value(' '), DB::column('last')) // CONCAT("first", ?, "last")
DB::length('name')                // Character count (engine-specific SQL)
DB::lower('email')                // LOWER("email")
DB::upper('name')                 // UPPER("name")
DB::trim('value')                 // TRIM("value")
DB::replace('name', 'old', 'new') // REPLACE("name", ?, ?)
DB::substring('name', 1, 3)       // Substring (engine-specific SQL)

// Example: use in a query
DB::query('users')
    ->select('id', DB::upper('name'), DB::coalesce(DB::column('nickname'), DB::column('name')))
    ->whereGreaterThan(DB::length('name'), 3)
    ->orderBy(DB::ascending(DB::lower('name')))
    ->get();
```

### CASE expressions

Simple CASE compares one expression with each `WHEN` value:

```php
$label = DB::case('status')
    ->when('active', 'Active')
    ->when('pending', 'Pending')
    ->otherwise('Other');
```

Searched CASE uses the existing WHERE predicates, including nested groups:

```php
$label = DB::caseWhen(
    fn ($q) => $q->whereEqual('number', 1)->orWhereNull('number'),
    'missing',
)->when(
    fn ($q) => $q->whereIn(DB::substring('name', 1, 1), ['A', 'E', 'I', 'O', 'U'])
        ->whereGreaterThan(DB::length('name'), 1),
    'vowel',
)->otherwise('other');

DB::query('users')->whereEqual('id', 1)->update(['label' => $label]);
```

The builders are immutable and can be used wherever an expression is accepted.
Strings in `when()` and `otherwise()` are bound values; use `DB::column()` or
another expression for a column or computed result. Omitting `otherwise()`
returns NULL when no branch matches. A simple CASE `when(null, ...)` does not
match NULL; use a searched CASE with `whereNull()` instead. CASE conditions
must contain only WHERE predicates, and subqueries are not supported. Result
types and other CASE behaviour follow the database; use compatible branch types.

Arithmetic helpers take two expressions; use `DB::column()` for column names and
`DB::value()` for literals. They use the database's native arithmetic semantics,
which can differ for integer division, division by zero, overflow and result types.
Numeric literal parameters are cast to `BIGINT` or a floating-point type on
Firebird, PostgreSQL and SQL Server so that their types are known during compilation.
On PHP 8.3, Firebird integer literal parameters are instead cast to `INTEGER`
to support older Firebird clients, limiting them to -2147483648 through 2147483647.
PHP 8.4 and later retain `BIGINT` casts. Column operands and raw SQL are not narrowed.
On PHP 8.3, Firebird multiplication and division results are cast to
`DOUBLE PRECISION` so older clients can read them, including nested expressions.
This can lose precision for large integers; division still follows Firebird's
native semantics before the result is cast.
`DB::modulus()` uses `MOD()` except on SQL Server, where it uses `%`. SQLite
must be built with `SQLITE_ENABLE_MATH_FUNCTIONS`. For portable results use
integer operands and a non-zero divisor: supported non-integer types, rounding
and division-by-zero behaviour differ across engines.

`DB::length()` counts Unicode code points, including trailing spaces, rather
than bytes or user-perceived characters. It returns `NULL` for `NULL` input.
SQLite's `LENGTH()` stops at the first U+0000 character; PostgreSQL text does
not accept U+0000.

### Quoting helpers

Quote identifiers for use in raw SQL expressions.

```php
DB::wrapColumn('name');          // e.g. "name" or `name`
DB::wrapColumn('users.name');    // e.g. "users"."name"
DB::wrapTable('users');          // Applies table prefix and quotes
```

### Debug / inspect

```php
$query = DB::query('users')->whereEqual('active', 1)->orderBy(DB::ascending('name'));

$query->toSql();       // The compiled SQL string
$query->getBindings(); // The bound parameter values
```

Positional bindings passed directly to a connection or to `DB::raw()` must be
zero-based lists; invalid lists throw `InvalidArgumentException`. The values
passed to `whereIn()`, `whereNotIn()`, `whereRaw()`, `havingRaw()` and
`orHavingRaw()` may use arbitrary keys, which are ignored in favour of
iteration order.

### CTEs, unions, subqueries

```php
// Common Table Expression
$cte = DB::query()
    ->select('user_id', DB::raw('SUM(amount) AS total'))
    ->from('orders')
    ->groupBy('user_id');
DB::withCte('totals', $cte)
    ->select('*')
    ->from('totals')
    ->get();

// Recursive CTE
DB::query('tree')
    ->withRecursiveCte(
        'tree',
        DB::query('categories')->whereNull('parent_id'), // Initial (anchor)
        DB::query('categories')                          // Recursive
            ->join('tree', ['categories.parent_id' => 'tree.id']),
    )
    ->get();

// Union / Union All
$active = DB::query('users')->whereEqual('active', 1);
$admins = DB::query('users')->whereEqual('role', 'admin');
$active->union($admins)->get();
$active->unionAll($admins)->get();

// Subquery in FROM
$sub = DB::query('orders')->select('user_id', DB::raw('SUM(amount) AS total'))->groupBy('user_id');
DB::query('sub')->fromSub($sub, 'sub')->get();

// Subquery in SELECT
DB::query('users')->selectSub(
    fn($q) => DB::query('orders')->select(DB::raw('COUNT(*)'))->whereRaw('"orders"."user_id" = "users"."id"'),
    'order_count',
)->get();
```

### Transactions

Use `forUpdate()` inside a transaction to lock selected rows until the transaction
commits or rolls back. Like other fluent modifiers, it returns a new query.

```php
DB::transaction(function () {
    $user = DB::query('users')->select('*')
        ->whereEqual('id', 1)
        ->orderBy(DB::ascending('id'))
        ->forUpdate()
        ->first();

    DB::query('users')->whereEqual('id', 1)->update(['name' => 'Updated']);
});
```

```php
// Transaction handling - retries on concurrency errors, rolls back on others
DB::transaction(function () {
    DB::query('users')->insert(['name' => 'Alice', 'email' => 'alice@example.com']);
});

// Not all databases support DDL statements in transactions - use this safe wrapper
DB::transactionDDL(function () {
...
});

// Not all databases allow you to insert into auto-increment columns - use this safe wrapper
DB::identityInsert('users', function () {
    DB::query('users')->insert(['id' => 1, 'name' => 'Alice']);
});
```

On PHP 8.3 with Firebird, use the library's transaction methods rather than
mixing them with transaction calls on the underlying PDO handle. The library
temporarily disables PDO autocommit as a workaround for
[php-src#8735](https://github.com/php/php-src/issues/8735). PHP 8.4 and
later use PDO's native transaction handling. Statement caching is disabled
for Firebird on all PHP versions because retained prepared statements can
prevent schema changes. On PHP 8.3, reusing a prepared statement after commit
or rollback also cannot start a new implicit transaction.

## Test matrix

Docker images are used to run tests against the following databases and versions:

| Database   | Versions                                               |
|------------|--------------------------------------------------------|
| MySQL      | 8.0, 8.4, 9.7                                          |
| MariaDB    | 10.6, 10.11, 11.4, 11.8, 12.2                          |
| Percona    | 8.0                                                    |
| PostgreSQL | 14, 15, 16, 17, 18                                     |
| SQLServer  | 2019, 2022, 2025                                       |
| Firebird   | 5.0                                                    |
| SQLite     | As provided to PHP by the server (does not use docker) |

The following steps may be useful to install the ODBC driver for SQLServer on OSX:

```
brew tap microsoft/mssql-release https://github.com/Microsoft/homebrew-mssql-release
brew update
HOMEBREW_NO_ENV_FILTERING=1 ACCEPT_EULA=Y brew install msodbcsql18 mssql-tools18
odbcinst -j
```

## Continuous integration scripts

```bash
# Run phpcs, phpunit, phpstan and infection for the latest version of each database
composer ci

# Run tests for a specific version of a database
composer test-mariadb-11.8
composer test-pgsql-18
composer test-sqlsrv-2025
composer test-firebird-5
composer test-percona-8

# Run database tests for all versions of a database
composer test-mysql-all

# Run database tests for all versions of all databases
composer test-all
```

`composer ci` initialises the README badges to failing and updates them after
each successful check using the `fisharebest/badge` development dependency.
Coverage and mutation badges are generated from the reports in `build/`.

## Test environment

Docker is used to create database containers for testing.
After installing the PHP SQL-Server extension, you probably need to install
the ODBC driver from Microsoft.

```
brew install --cask docker
# Open the docker GUI application, and accept the terms and conditions.

brew trust --formula microsoft/mssql-release/msodbcsql18

brew tap microsoft/mssql-release https://github.com/Microsoft/homebrew-mssql-release
HOMEBREW_ACCEPT_EULA=Y brew install msodbcsql18 unixodbc
```
