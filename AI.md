# Project information for AI assistants

This PHP project is a data abstraction layer that implements schema
migrations in SQLite, MySQL, MariaDB, PostgreSQL, SQL-Server, and Firebird.

Core functionality includes:

* Defining an in-memory representation of a database schema, including tables, columns, indexes, and foreign keys.
* Introspecting an existing database to populate an in-memory schema representation.
* Creating DDL statements to migration the existing database schema to match the in-memory representation.

## Design philosophy

* Where a RDBMS supports ANSI standard SQL, we will use it.  For example, if a RDBMS supports both `INT` and `INTEGER` for a data-type, we will use `INTEGER`.
* We do not attempt to abstract away differences between RDBMSs.  If a RDBMS does not support a feature, then it is not supported by the project.  For example, if a RDBMS does not support `CHECK` constraints, so the project will not support them.
* All `TEXT` and `VARCHAR` columns will use UTF8 with a case-sensitive, accent-sensitive (binary) collation.

## Coding standards

* Always use `declare(strict_types=1);`.
* Always write local variables and function parameters names in `$snake_case`.
* Always follow PSR-12 coding standards. Use `vendor/bin/phpcbf` and `vendor/bin/phpcs`.
* Always add PHPdocs for `array` and `list` types. Do not use redundant annotations. Use `vendor/bin/phpstan`.
* Always write tests for new features and bug fixes. Use `vendor/bin/phpunit`.
* Calls to functions within the project should use named parameters for better readability.  Calls to standard PHP functions should not use them.
* In constructors with promoted properties, each parameter should be on a new line.
* In multi-line constructs where a trailing comma is allowed, it should be used. This includes function calls, array definitions, and parameter lists in function definitions.

Comments should be written using British English spellings, rather than American English.  Avoid Oxford commas.

## Code quality tools

* Use `vendor/bin/phpcs` to check for code style issues.

* Use `vendor/bin/phpcbf` to fix code style issues.

* Use `vendor/bin/phpstan` to run static analysis checks.

* Use `composer ci` to run the full CI pipeline against the latest version of each RDBMS.

* For testing compatibility with older versions of databases, use `composer test-mysql`, `composer test-mariadb`, `composer test-postgresql`.  These should only be used when testing code changes for that specific RDBMS.
